# Crokis Pro

SaaS B2B en español de Guatemala para talleres de personalización textil (serigrafía, bordado, sublimación, vinil, transfer). Dos aplicaciones en un mismo proyecto: el **workspace del taller** (multi-tenant) y el **panel admin de Crokis** (equipo interno). El contexto de negocio completo está en `docs/contexto-del-producto.md`.

## Stack

Laravel 13 · PHP 8.3 · PostgreSQL 16+ · Livewire 4 (trae Alpine) · Tailwind CSS 4 · Vite. Sin kits de UI (nada de Filament, Jetstream ni Bootstrap): los componentes Blade son propios y replican el diseño.

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed        # en local siembra también los datos de demostración
npm run build                     # o `npm run dev`
php artisan serve
php artisan test                  # usa la base crokis_test
vendor/bin/pint                   # formato
```

Cuentas de demostración (solo en local, contraseña `CrokisDemo2026`): `paolo@monobranding.gt` (Dueño), `luis@monobranding.gt` (Gerente), `marta@monobranding.gt` (Ventas), `sofia@elquetzal.gt` (tres talleres), `mynor@serigrafiaelquetzal.gt` (Operario), `julio@crokis.com` (Super-admin), `carlos@crokis.com` (Soporte). Con `MAIL_MAILER=log`, el código de verificación sale en `storage/logs/laravel.log`.

## Idioma del código

El **dominio va en español** (tablas, columnas, modelos, servicios, componentes, rutas, variables): `ventas.pedidos`, `Taller`, `GestorInvitaciones`, `<x-boton>`. Lo propio del framework queda en inglés: `id`, `created_at`, `updated_at`, `deleted_at`, `password`, carpetas (`Models`, `Http`, `Services`) y métodos de Laravel. Sin tildes ni eñes en identificadores (`configuracion`, `dueno`). Textos de interfaz en español de Guatemala con voseo («Revisalo», «Ingresá»).

## Base de datos

- **Un esquema por dominio**: `seguridad`, `plataforma`, `comunicacion`, `auditoria`, `catalogo`, `ventas`, `produccion`, `logistica`, `inventario`, `finanzas`, `soporte`. `public` es solo infraestructura del framework. Los modelos declaran su tabla calificada: `protected $table = 'ventas.pedidos'`.
- **Dinero**: enteros en centavos, columnas `*_centavos`. **Fechas**: `timestampTz`, sufijo `_at` (instante) o `_el` (fecha sin hora).
- **Listas cerradas**: columna `string` + CHECK (`Esquema::valoresPermitidos`), con un enum PHP en `app/Enums` cuando el código decide sobre ella.
- **IDs**: `id` numérico interno; en las URL siempre `uuid` (trait `TieneUuid`).
- Helpers de migración en `App\Support\BaseDatos\Esquema`.
- En validaciones, `Rule::unique(Modelo::class, 'columna')` (nunca el nombre de tabla con punto: Laravel lo toma como conexión).

## Multi-taller (tenencia)

Todo dato operativo lleva `taller_id` y está aislado en dos capas:

1. **Eloquent**: trait `PerteneceATaller` (scope global `AlcanceTaller` + asigna `taller_id` al crear).
2. **PostgreSQL**: Row-Level Security sobre las tablas de `Esquema::TABLAS_POR_TALLER`, leyendo `app.ambito` / `app.taller_id` de la conexión.

`App\Support\Tenencia\ContextoTaller` es la única fuente del ámbito: `taller` (middleware `taller.actual`), `plataforma` (panel admin, consola, colas) o ninguno (no se ve ninguna fila). Una tabla nueva con `taller_id` se agrega a `TABLAS_POR_TALLER` y su modelo usa `PerteneceATaller`. Una persona puede pertenecer a varios talleres: su rol vive en `seguridad.membresias`.

## Acceso y permisos

- **Login tokenizado**: guard `token-sesion` (`GestorSesiones`). La cookie lleva un token aleatorio; la base guarda solo su SHA-256 (`seguridad.tokens_sesion`) y cada petición se valida contra esa fila. Dispositivo nuevo → código de 6 dígitos por correo (`GestorCodigos`); luego queda de confianza 30 días (`GestorDispositivos`). `ServicioIngreso` orquesta todo.
- **Permisos**: claves `modulo.accion` en `config/permisos.php`, sembradas a `seguridad.permisos` / `rol_permiso`. Se consultan con lo normal de Laravel: `$usuario->can('usuarios.gestionar')`, `@can`, `->middleware('can:…')`, `$this->authorize(…)` (los resuelve `Gate::before`). **Toda acción valida su permiso en el servidor**; ocultar un botón no alcanza.
- **Reglas de usuarios** (no cambiar el propio rol, dueño principal intocable, siempre un Super-admin): `App\Services\Usuarios\*`. Las pantallas llaman a esos servicios, no reimplementan reglas.
- **Bitácora**: toda acción sensible pasa por `App\Services\Auditoria\Bitacora::registrar()`.
- Tipo, estado, rol y contraseña nunca se asignan en masa: `forceFill` dentro de un servicio.

## Estructura

```
app/Enums                 enums del dominio
app/Models/<Esquema>      un directorio por esquema de base de datos
app/Services/<Area>       reglas de negocio (Acceso, Usuarios, Auditoria, Comunicacion…)
app/Http/Controllers      controladores finos (acceso y páginas simples)
app/Livewire/<Area>       pantallas interactivas (Taller, Admin, Compartido)
app/Support               infraestructura (BaseDatos, Tenencia, Navegacion)
resources/views/components   componentes Blade propios; layouts en components/layouts
routes/web.php · taller.php · admin.php
```

Controladores y componentes Livewire son finos: validan, autorizan y delegan en un servicio. Nada de consultas ni reglas de negocio en Blade.

## Portar una pantalla del diseño

Los prototipos (`*.dc.html`) son la referencia visual y de comportamiento; se replican con valores **exactos**, sin reinterpretar.

- **Clases Tailwind, no `style=""`**. Tokens de `resources/css/app.css` cuando el color existe (`text-tinta`, `bg-primario`, `border-borde`…); valor arbitrario para lo demás (`text-[13.5px]`, `bg-[#FFFDF8]`, `gap-[11px]`). `style` solo para valores que salen de datos (el ancho de una barra de progreso).
- **Acento = color de marca del taller.** Cada taller puede tener su `color_marca` (`plataforma.talleres`); el layout del taller emite un `:root{--color-primario…}` calculado por `App\Support\Marca\PaletaDeMarca` y repinta todo el workspace (no el panel admin ni el acceso). Por eso el acento se escribe siempre con los tokens (`bg-primario`, `text-primario-fuerte`, `var(--color-primario)`, `stroke="var(--color-primario)"`, `color-mix(in srgb, var(--color-primario) 12%, transparent)` para sombras y tintes), nunca con `#0E7480` ni `rgba(14,116,128,…)`. Lo semántico (éxito, ámbar, coral, error) es fijo y no sigue la marca.
- **Ojo con `box-sizing`**: los prototipos usan `content-box` salvo que el elemento diga `box-sizing:border-box`; Tailwind usa `border-box` siempre. Un elemento del prototipo con ancho/alto/flex-basis fijo **y** padding o borde mide más de lo que dice: sumá padding y borde (`flex:0 0 252px` + borde de 1px → `flex-[0_0_253px]`).
- **Responsivo**: la prop `vista` del prototipo se vuelve CSS. Móvil es la base; escritorio lleva el prefijo `lg:`.
- `style-hover` / `style-focus` / `style-active` del prototipo → `hover:` / `focus:` / `active:`.
- **Estados**: toda pantalla de datos contempla con datos, cargando (skeleton), vacío y error, tal como los dibuja el prototipo.
- **Componentes compartidos** (no duplicar): `<x-icono>`, `<x-boton>`, `<x-campo>`, `<x-alerta>`, layouts `<x-layouts.acceso>`, `<x-layouts.taller>`, `<x-layouts.admin>`. Íconos en `config/iconos.php`. Los componentes de una pantalla van en su propia carpeta (`components/configuracion/…`).
- **Accesibilidad**: `<button>`, `<a href>`, `<label for>` reales (nunca `div` con `onClick`), `aria-label` en botones de solo ícono, foco visible, objetivos táctiles de 44 px en móvil.
- **Alpine** para lo que es solo de interfaz (menús, modales, pestañas, máscaras); **Livewire** para datos y formularios. Comportamientos reutilizables en `resources/js/comportamientos` (`cuentaRegresiva`, `codigoDeVerificacion`, `dinero`: máscara de centavos primero).
- La CSP no permite `<script>` en línea sin nonce: el JavaScript va en `resources/js` o en atributos de Alpine.

## Pruebas

PHPUnit contra PostgreSQL real (`crokis_test`), porque esquemas, CHECK y Row-Level Security son parte del diseño. `Livewire::test()` no pasa por el middleware: el ámbito se fija a mano con `trabajarEn()`; lo que dependa del middleware (taller suspendido, tipo de cuenta) se prueba con una petición HTTP. `Tests\TestCase` siembra roles y permisos y trae ayudas (`crearTaller()`, `crearMiembro()`, `crearInterno()`, `entrarComo()`). Toda pantalla nueva trae pruebas de: acceso por rol (quién entra y quién recibe 403), aislamiento entre talleres y sus reglas de negocio.
