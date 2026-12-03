# Crokis Pro

Plataforma SaaS para talleres de personalización textil y promocional de Guatemala (serigrafía, bordado, sublimación, vinil, transfer): pedidos, producción, inventario, clientes, entregas y finanzas en un solo lugar.

Un mismo proyecto contiene dos aplicaciones:

- **Workspace del taller** (`/`): lo usa cada taller. Multi-taller, con roles Dueño / Admin, Gerente / Producción, Ventas / Recepción y Operario.
- **Panel de administración de Crokis** (`/admin`): lo usa el equipo interno. Roles Super-admin y Soporte.

Ambos entran por el mismo login; el tipo de cuenta decide a dónde va cada persona y ninguna ve el otro mundo.

## Stack

| Capa | Tecnología |
|---|---|
| Backend | Laravel 13 · PHP 8.3 |
| Base de datos | PostgreSQL 16+ (esquemas por dominio y Row-Level Security) |
| Interfaz | Blade · Livewire 4 · Alpine.js · Tailwind CSS 4 · Vite |
| Pruebas | PHPUnit contra PostgreSQL real |

## Puesta en marcha

Requisitos: PHP 8.3 con `pdo_pgsql`, Composer, Node 22 y PostgreSQL (o Docker).

```bash
# 1. Servicios (PostgreSQL + buzón de correo de prueba). Si ya tenés PostgreSQL local, saltá este paso
#    y creá el rol y las bases con docker/postgres/init.sql.
docker compose up -d

# 2. Dependencias y entorno
composer install
npm install
cp .env.example .env
php artisan key:generate

# 3. Base de datos: esquemas, tablas, roles, catálogos y datos de demostración
php artisan migrate --seed

# 4. Assets y servidor
npm run build          # o `npm run dev` mientras desarrollás
php artisan storage:link
php artisan serve
```

Con [Laravel Herd](https://herd.laravel.com) en Mac: `herd link crokis && herd secure`, y en `.env` poné `APP_URL=https://crokis.test` y `SESSION_SECURE_COOKIE=true`.

### Cuentas de demostración

Solo se siembran en entorno `local`. Contraseña de todas: `CrokisDemo2026`.

| Correo | Quién es |
|---|---|
| `paolo@monobranding.gt` | Dueño de Mono Branding (plan de pago) |
| `luis@monobranding.gt` | Gerente / Producción |
| `marta@monobranding.gt` | Ventas / Recepción |
| `sofia@elquetzal.gt` | Acceso a tres talleres (pantalla «Elegí tu taller») |
| `julio@crokis.com` | Super-admin del panel |
| `carlos@crokis.com` | Soporte del panel |

**Demostración para una empresa con varias sucursales** (Visión Digital, datos de prueba): `php artisan crokis:demo-vision [--fresh]` siembra cuatro sucursales con su equipo, catálogo, pedidos y reportes, en el plan Multitaller. Cuentas, guion de presentación y cómo cambiar los datos por los reales: [`docs/demo-vision-digital.md`](docs/demo-vision-digital.md). Entra con `direccion@visiondigital.demo` (las cuatro sucursales) o `regional@visiondigital.demo`.

El primer ingreso desde un navegador pide un **código de 6 dígitos** que llega por correo. En local, con `MAIL_MAILER=log`, el correo queda en `storage/logs/laravel.log`; con Docker, usá Mailpit (`MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`) y abrí <http://localhost:8025>.

### Primer administrador en producción

No hay registro abierto. La primera cuenta se crea por consola y el resto se invita desde el panel:

```bash
php artisan migrate --seed --force      # en producción no siembra datos de demostración
php artisan crokis:crear-admin "Nombre Apellido" correo@crokis.com
```

## Seguridad

- **Login tokenizado.** Al iniciar sesión se emite un token aleatorio que viaja en una cookie cifrada, `HttpOnly` y `SameSite`. La base guarda solo su SHA-256 (`seguridad.tokens_sesion`) y cada petición se valida contra esa fila: cerrar sesión, cambiar la contraseña o desactivar a alguien revoca sus sesiones al instante.
- **Verificación en dos pasos por dispositivo.** Un navegador nuevo pide un código de 6 dígitos enviado al correo (5 minutos de vigencia, 5 intentos). Después queda como dispositivo de confianza durante 30 días (7 para el equipo interno de Crokis, que entra a los datos de todos los talleres).
- **Bloqueo por intentos.** Cinco contraseñas incorrectas bloquean ese correo 15 minutos; un dispositivo de confianza lleva su propio contador, así nadie deja afuera a otra persona equivocándose a propósito. El mensaje de error nunca revela si un correo existe.
- **Sin registro abierto.** Las cuentas nacen de una invitación con enlace de un solo uso, que se anula si desactivan a la persona. A una cuenta que ya existe nunca se le cambia la contraseña desde una invitación.
- **Permisos en el servidor.** Cada rol es un conjunto de permisos guardado en la base (`seguridad.rol_permiso`); rutas y acciones los validan siempre, además de ocultar el menú.
- **Aislamiento entre talleres en dos capas**: scope global de Eloquent y Row-Level Security de PostgreSQL. Una consulta que olvide el filtro tampoco puede leer ni escribir datos de otro taller.
- **«Entrar como este taller»** (soporte): el equipo interno trabaja dentro de un taller con la identidad de su dueño, con permiso propio (`admin.talleres.entrar_como`) y un motivo escrito. Es una sesión aparte de 60 minutos duros (no se renueva con el uso), atada a ese taller, revocable y que deja de valer si quien la abrió se desactiva. El dueño recibe un aviso, un banner permanente muestra la salida, la bitácora registra a la persona de Crokis y no al dueño, y mientras dura no se cambian contraseña, correo ni equipo, ni se cambia de taller.
- **Bitácora de solo inserción** (`auditoria.registros`): la base rechaza cualquier `UPDATE` o `DELETE`. La única salida es la depuración mensual de lo que pasa de 24 meses, y la base solo la admite para registros de más de 12 meses.
- Cabeceras de seguridad y Content Security Policy con nonce en toda respuesta.

> El rol de PostgreSQL de la aplicación **no debe ser superusuario ni tener `BYPASSRLS`**: esos roles se saltan Row-Level Security. `docker/postgres/init.sql` lo crea bien.

### Lista para producción

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con `https`.
- `SESSION_SECURE_COOKIE=true` (las cookies de sesión, token y dispositivo solo viajan por HTTPS; con `APP_ENV=production` ya queda así por defecto).
- Un servicio de correo real (`MAIL_*`): sin correo no llegan códigos ni invitaciones.
- `TRUSTED_PROXIES` con las IP del balanceador o proxy, si hay uno delante: sin eso, los límites por IP se comparten entre todos los visitantes.
- El servidor web solo debe atender el dominio de `APP_URL` (la aplicación también rechaza cualquier otro `Host`).
- Cron: `* * * * * php artisan schedule:run` (depura tokens y códigos vencidos, renueva suscripciones y genera sus facturas a las 06:30 y manda a las 07:00, hora de Guatemala, los avisos de pedidos por vencer y atrasados). Sin el cron no hay renovaciones ni avisos.
- PHP con `upload_max_filesize` ≥ 52M y `post_max_size` ≥ 60M (el arte de un pedido llega a 50 MB; fotos y logos, 5 MB). Con PHP-FPM ya lo fija `public/.user.ini`. Si hay Nginx delante, `client_max_body_size 60m;`.
- `php artisan config:cache route:cache view:cache` en cada despliegue.

## Base de datos

Un esquema por dominio; `public` queda para la infraestructura del framework.

| Esquema | Contiene |
|---|---|
| `seguridad` | usuarios, roles, permisos, membresías, invitaciones, tokens de sesión, dispositivos de confianza, códigos |
| `plataforma` | talleres, horarios, planes, cupones, suscripciones, facturas, transportistas, feature flags |
| `comunicacion` | notificaciones, preferencias de aviso, plantillas de correo y de mensajes |
| `auditoria` | bitácora de acciones sensibles |
| `catalogo` | técnicas, categorías, características, servicios, escalas de precio |
| `ventas` | clientes, pedidos, ítems, mockups, historial |
| `produccion` | máquinas, capacidad por técnica, programación |
| `logistica` | envíos y sus fases |
| `inventario` | insumos y movimientos |
| `finanzas` | pagos y gastos |
| `soporte` | centro de ayuda y tickets |

Todo monto se guarda como entero en centavos.

## Desarrollo

```bash
php artisan test          # pruebas (base crokis_test)
vendor/bin/pint           # formato de código
```

**Recorrido de navegador** (`tests/e2e/recorrido.mjs`): entra con cada cuenta de demostración, sigue los enlaces y avisa de errores 5xx, de consola o textos de error. Con la app corriendo y `npm i --no-save playwright && npx playwright install chromium`:

```bash
node tests/e2e/recorrido.mjs paolo@monobranding.gt /              # escritorio
node tests/e2e/recorrido.mjs julio@crokis.com /admin --ancho=390 --alto=844 --max=25
```

También hay un flujo manual en GitHub (Actions → «Recorrido de navegador») para correrlo antes de un despliegue.

Las convenciones del proyecto (idioma del código, tenencia, permisos y cómo portar una pantalla del diseño) están en [`CLAUDE.md`](CLAUDE.md). El contexto de negocio, en [`docs/contexto-del-producto.md`](docs/contexto-del-producto.md).

## Estado

Están construidos todos los módulos del documento de contexto:

- **Workspace del taller:** Inicio, Pedidos (lista, tablero, detalle, crear y entregas), Producción, Catálogo, Máquinas y capacidad, Inventario, Clientes, Finanzas (cobros y gastos), Reportes, Configuración, Mi cuenta, Ayuda y el asistente de alta.
- **Panel admin de Crokis:** Dashboard, Talleres (con «Entrar como este taller»), Soporte, Usuarios internos, Planes (planes, cupones y suscripciones) y Configuración (general, correos, funciones, auditoría y transportistas).
- **Ciclo de cobro manual:** solicitud de plan, renovación, factura imprimible, pago vencido y solo lectura. Sin pasarela de pago todavía.

Lo que sigue abierto, y por qué, está en [`docs/pendientes.md`](docs/pendientes.md). Cómo publicarlo, en [`docs/despliegue.md`](docs/despliegue.md).
