# Despliegue de Crokis Pro

Guía para publicar la aplicación. Recomendaciones elegidas por sencillez y por lo que el sistema necesita; cambiá lo que tu infraestructura ya resuelva mejor.

## Qué necesita
- **PHP 8.3** (con `pdo_pgsql`, `mbstring` y `fileinfo`, además de lo habitual de Laravel), **PostgreSQL 16**, **Node 22** solo para compilar assets y un servidor web (Nginx).
- **HTTPS** obligatorio: las cookies de sesión, token y dispositivo van con `Secure` en producción.
- Un **cron cada minuto**: `* * * * * cd /ruta/crokis-pro && php artisan schedule:run >> /dev/null 2>&1`. Sin él no hay renovación de suscripciones (06:30), avisos de pedidos (07:00), depuración de accesos (03:10) ni de la bitácora (día 1, 03:40).
- No hay cola de trabajos: el correo sale en la misma petición. No hace falta un worker.

## Recomendación de infraestructura
Un servidor virtual pequeño (2 vCPU y 4 GB bastan para empezar) con **Laravel Forge** o equivalente, más **PostgreSQL administrado** (o en el mismo servidor con respaldos). Es lo más simple de operar y de reemplazar. Si ya usás contenedores, `compose.yaml` muestra los servicios; para producción armá la imagen con `php:8.3-fpm`, sin copiar `.env` ni `node_modules`.

## Pasos
1. **Base de datos.** Creá la base y el rol de la aplicación con `docker/postgres/init.sql` como guía. El rol **no debe ser superusuario ni tener `BYPASSRLS`**: esos roles se saltan Row-Level Security y el aislamiento entre talleres dejaría de funcionar en la base. Verificalo: `select rolsuper, rolbypassrls from pg_roles where rolname = 'crokis';` debe dar `f | f`.
2. **Entorno.** Copiá `.env.example` a `.env` y completá: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://tu-dominio` (la app solo acepta ese host), `DB_*`, `MAIL_*` y `TRUSTED_PROXIES` si hay balanceador. `php artisan key:generate` una sola vez; guardá la `APP_KEY` en un lugar seguro (sin ella las cookies existentes dejan de servir).
3. **Código.** `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`.
4. **Migraciones.** `php artisan migrate --force`. En producción **no** corre el `DemoSeeder`; `php artisan db:seed --force` solo siembra roles, permisos, catálogos, planes y ajustes por defecto, sin pisar lo que el equipo ya editó.
5. **Primer administrador.** `php artisan crokis:crear-administrador` crea la primera cuenta Super-admin; desde ahí se invita al resto del equipo interno.
6. **Caché.** `php artisan config:cache route:cache view:cache` en cada despliegue (y `php artisan storage:link` la primera vez, para los logos).
7. **Servidor web.** Apuntá la raíz a `public/`. Con Nginx: `client_max_body_size 60m;` (el arte de un pedido llega a 50 MB). Con PHP-FPM, `public/.user.ini` ya fija los límites de subida.

## Correo
Sin correo no llegan códigos de verificación ni invitaciones. Usá un servicio transaccional (Postmark, Amazon SES, Resend o Mailgun) por SMTP con `MAIL_*`, y configurá en el DNS de tu dominio **SPF, DKIM y DMARC** para que no caigan en spam. Definí el remitente (`MAIL_FROM_*`) y, en el panel admin, Configuración → General.

## Respaldos (antes de abrir al público)
- **Base de datos:** `pg_dump` diario con retención de 30 días y una copia fuera del servidor; si usás PostgreSQL administrado, activá los respaldos automáticos con recuperación a un punto en el tiempo. **Probá restaurar** al menos una vez.
- **Archivos:** el arte de los pedidos vive en `storage/app/private` y los logos en `storage/app/public`. Respaldalos (por ejemplo con `rclone` o `restic` a un almacenamiento de objetos) con la misma frecuencia que la base: sin ellos, una restauración de la base deja pedidos sin sus archivos.

## Operación
- **Salud:** `GET /up` responde 200 si la aplicación arranca; úsalo en el balanceador y en el monitoreo externo.
- **Errores:** los errores no controlados van a `storage/logs`. Recomendado: un servicio de seguimiento de errores (Sentry u otro) y una alerta cuando el cron deje de correr.
- **Actualizar:** `php artisan down` solo si una migración lo exige (la página 503 ya está diseñada); `git pull`, instalar, `migrate --force`, cachés y `php artisan up`.
- **Recorrido de verificación:** antes de cada despliegue importante, `tests/e2e/recorrido.mjs` o el flujo manual «Recorrido de navegador» de GitHub Actions.

## Pagos de suscripción
Hoy son manuales: el taller solicita el cambio y el equipo confirma el pago desde Planes → Suscripciones (`GestorDeSuscripciones::marcarPagada` y `ConfirmacionDeSolicitudes`). Cuando se elija una pasarela, esos dos servicios son los únicos puntos que el aviso de pago confirmado debe llamar; el resto del ciclo (renovación, mora, solo lectura) ya funciona. Ver `docs/pendientes.md`.
