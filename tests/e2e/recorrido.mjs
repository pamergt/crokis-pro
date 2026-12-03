// Recorrido de la aplicación real con un rol: entra con las cuentas de demostración, sigue los
// enlaces internos (hasta --max páginas) y reporta estados HTTP >= 400, errores de consola,
// respuestas 5xx (también las de Livewire) y textos de error en pantalla.
//
//   node tests/e2e/recorrido.mjs <correo> [ruta-inicial] [--ancho=1440] [--alto=900] [--max=45]
//
// Variables: APP_BASE (por defecto http://127.0.0.1:8000), DEMO_PASSWORD (CrokisDemo2026), SUCURSAL (la sucursal a la que
// entrar con cuentas de varias; por defecto la primera) y
// LARAVEL_LOG (storage/logs/laravel.log: de ahí se lee el código de verificación con MAIL_MAILER=log).
// Requiere `playwright` instalado (`npm i --no-save playwright && npx playwright install chromium`).
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const [correo, inicio = '/', ...resto] = process.argv.slice(2);
if (!correo) {
    console.error('Uso: node tests/e2e/recorrido.mjs <correo> [ruta-inicial] [--ancho=] [--alto=] [--max=]');
    process.exit(2);
}
const opcion = (nombre, porDefecto) => resto.find((a) => a.startsWith(`--${nombre}=`))?.split('=')[1] ?? porDefecto;
const BASE = process.env.APP_BASE ?? 'http://127.0.0.1:8000';
const PASSWORD = process.env.DEMO_PASSWORD ?? 'CrokisDemo2026';
const LOG = process.env.LARAVEL_LOG ?? path.resolve(import.meta.dirname, '../../storage/logs/laravel.log');
const MAX = Number(opcion('max', 45));
const EXCLUIR = /\/(salir|exportar|arte|mockup|descargar|impersonacion|legal|facturas)\b|\.(pdf|csv|png|jpg|zip)(\?|$)|storage\//i;
const MARCAS = /No pudimos cargar|Algo salió mal|Whoops|Server Error|Internal Server Error|SQLSTATE|Undefined|ErrorException|TypeError|Call to /;
const estado = path.join(os.tmpdir(), `crokis-e2e-${new URL(BASE).port || 80}-${correo.replace(/[^a-z0-9]/gi, '_')}.json`);

const navegador = await chromium.launch();
const contexto = await navegador.newContext({ viewport: { width: Number(opcion('ancho', 1440)), height: Number(opcion('alto', 900)) } });
const pagina = await contexto.newPage();
let actual = '';
const hallazgos = [];
const nota = (tipo, detalle) => hallazgos.push({ pagina: actual, tipo, detalle: String(detalle).slice(0, 220) });
pagina.on('console', (m) => { if (m.type() === 'error' && !/favicon/.test(m.text())) nota('consola', m.text()); });
pagina.on('pageerror', (e) => nota('js', e));
pagina.on('response', (r) => { if (r.status() >= 500) nota(`http ${r.status()}`, r.url()); });

async function iniciarSesion() {
    await pagina.goto(`${BASE}/ingresar`);
    await pagina.fill('#campo-correo', correo);
    await pagina.fill('#campo-password', PASSWORD);
    await Promise.all([pagina.waitForNavigation(), pagina.click('button[type=submit]')]);
    if (pagina.url().includes('/verificar')) {
        const codigo = [...fs.readFileSync(LOG, 'utf8').matchAll(/\*\*(\d{6})\*\*/g)].pop()?.[1];
        if (!codigo) throw new Error('No encontré el código de verificación en el log');
        await pagina.locator('#codigo-1').click();
        await pagina.keyboard.type(codigo);
        await Promise.all([pagina.waitForNavigation(), pagina.click('form[action$="/verificar"] button[type=submit]:not([form])')]);
    }
    if (/\/(ingresar|verificar)/.test(pagina.url())) throw new Error(`No se pudo iniciar sesión: ${pagina.url()}`);
    fs.writeFileSync(estado, JSON.stringify(await contexto.storageState()));
}

// Con acceso a varias sucursales aparece «Elegí tu taller»: se entra a la que diga SUCURSAL (o a la primera).
async function elegirSucursal() {
    if (!pagina.url().includes('/talleres')) return;
    const boton = process.env.SUCURSAL ? pagina.locator(`button:has-text("${process.env.SUCURSAL}")`).first() : pagina.locator('form[action$="/talleres"] button[type=submit]').first();
    await Promise.all([pagina.waitForNavigation(), boton.click()]);
}

if (fs.existsSync(estado)) {
    await contexto.addCookies(JSON.parse(fs.readFileSync(estado, 'utf8')).cookies);
    await pagina.goto(`${BASE}${inicio}`);
    if (pagina.url().includes('/ingresar')) await iniciarSesion();
} else {
    await iniciarSesion();
}
await pagina.goto(`${BASE}${inicio}`);
await elegirSucursal();

const cola = [inicio];
const vistas = new Set();
while (cola.length && vistas.size < MAX) {
    const ruta = cola.shift();
    if (vistas.has(ruta)) continue;
    vistas.add(ruta);
    actual = ruta;
    try {
        const r = await pagina.goto(`${BASE}${ruta}`, { waitUntil: 'load', timeout: 25000 });
        await pagina.waitForTimeout(2200); // deja cargar los componentes diferidos
        const codigo = r?.status() ?? 0;
        if (codigo >= 400) nota(`http ${codigo}`, ruta);
    } catch (e) {
        nota('navegación', e.message);
        continue;
    }
    const marca = (await pagina.evaluate(() => document.body.innerText)).match(MARCAS);
    if (marca) nota('texto de error', marca[0]);
    for (const enlace of await pagina.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => a.href))) {
        let url;
        try { url = new URL(enlace); } catch { continue; }
        if (url.origin !== BASE) continue;
        const destino = url.pathname + url.search;
        if (!EXCLUIR.test(destino) && !vistas.has(destino) && !cola.includes(destino)) cola.push(destino);
    }
}

await navegador.close();
console.log(`${correo}: ${vistas.size} páginas`);
const unicos = [...new Map(hallazgos.map((h) => [h.pagina + h.tipo + h.detalle, h])).values()];
for (const h of unicos) console.log(`  [${h.tipo}] ${h.pagina} :: ${h.detalle}`);
if (unicos.length) process.exit(1);
console.log('  sin hallazgos');
