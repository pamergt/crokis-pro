# Demostración para Visón Digital

Una empresa de varias sucursales mirando Crokis Pro: cada sucursal es un taller aislado, las mismas personas entran a varias con un rol distinto en cada una, y quien dirige ve el grupo completo en una pantalla.

> **Antes de presentar, leé la sección 8.** No hay información pública de Visón Digital: el perfil (impresión digital y personalización textil y promocional, con cuatro sucursales), los nombres de las sucursales, las personas y los clientes son **de prueba**. Sirven para contar la historia; se cambian por los reales apenas se conozcan.

## 1. Dejar la demo lista

Con PostgreSQL arriba y el `.env` apuntando a una base de pruebas (nunca producción: el comando se niega a correr ahí):

```bash
php artisan crokis:demo-vison --fresh   # vacía la base y la recrea con la demo (pide confirmación)
php artisan crokis:demo-vison           # agrega la demo a la base actual (idempotente)
npm run build && php artisan serve
```

- **Corrélo el día anterior (o la mañana de la presentación) con `--fresh`.** Las fechas son relativas al día en que se siembra: así «hoy», «esta semana» y «los últimos 30 días» de los reportes cuadran con lo que se ve.
- Es determinista: con la misma versión del código siempre salen los mismos datos y la misma historia.
- No toca a Mono Branding ni a los demás talleres de `DemoSeeder`; son demos distintas. Para una base solo de Visón, usá una base aparte.
- **Fecha de la presentación.** «Ingresos del mes» de Inicio cuenta los cobros del mes calendario: en los primeros días del mes sale casi en cero (y «−100 % contra el mes anterior»). Presentá entre el 8 y el 28 del mes, o evitá esa tarjeta.
- **Dispositivo de confianza.** Un navegador nuevo pide un código de 6 dígitos por correo. Con `MAIL_MAILER=log` el código sale en `storage/logs/laravel.log` (busca el número entre `**`). Entrá una vez con cada cuenta que vayas a usar antes de la reunión: el equipo de los talleres queda de confianza 30 días, el interno 7.
- Para presentar fuera de tu computadora hace falta publicarla (`docs/despliegue.md`) o abrir un túnel hacia `php artisan serve`.

## 2. Cuentas

Contraseña de todas: `CrokisDemo2026`.

| Cuenta | Rol | Sucursales | Para qué usarla |
|---|---|---|---|
| `direccion@visondigital.demo` | Dueña / Admin | las 4 | La principal: vista consolidada, reportes, catálogo, plan |
| `regional@visondigital.demo` | Gerente | Zona 10, Mixco, Villa Nueva | Quien supervisa varias sucursales sin ser dueño |
| `gerencia.<sucursal>@visondigital.demo` | Gerente / Producción | 1 | El día a día de una sucursal (con una sola, no ve «Sucursales») |
| `ventas1.zona10@visondigital.demo` | Ventas / Recepción | Zona 10 y Mixco | Una persona, dos sucursales, permisos de ventas en las dos (clientes y pedidos; sin producción, inventario ni reportes) |
| `ventas1.<sucursal>@` · `ventas2.<sucursal>@` | Ventas / Recepción | 1 | Mostrador: clientes, cotizar, crear pedidos; de finanzas, solo los cobros de sus pedidos |
| `operario1.<sucursal>@` · `operario2.<sucursal>@` | Operario | 1 | Solo ve los pedidos que tiene asignados y avanza sus tareas; sin precios ni clientes |
| `julio@crokis.com` | Super-admin (Crokis) | — | Panel admin: talleres, planes, suscripciones, soporte |
| `carlos@crokis.com` | Soporte (Crokis) | — | Panel admin con permisos de soporte |

`<sucursal>` es `zona10`, `mixco`, `villanueva` o `xela`.

## 3. La historia que cuentan los datos

Cuatro sucursales con carácter propio. Las cifras de abajo son aproximadas (dependen del día en que se siembra); lo que importa es el sentido:

| Sucursal | Qué muestra | Dónde se ve |
|---|---|---|
| **Zona 10** (matriz) | La más grande y completa: cinco técnicas, ocho máquinas, 35 clientes. Crece un poco (≈ +15 %). Un cobro pagado de más y algún pedido atrasado. | Sucursales → primera fila |
| **Mixco** | La que más crece (≈ +30 % sobre los 30 días anteriores): sublimación, vinil y bordado. | Sucursales y Reportes |
| **Villa Nueva** | **El problema.** Serigrafía y DTF en volumen, trabaja por encima de su capacidad (≈ 90 %+), la única que vende menos que el mes anterior (≈ −15 %) y la que más pedidos tiene atrasados. | Sucursales (alertas), Producción, Máquinas y capacidad |
| **Quetzaltenango** | Recuperándose (≈ +8 %); es la que tiene **insumos por reponer**. | Sucursales (stock bajo), Inventario |

En conjunto el grupo vende ≈ +13 % frente a los 30 días anteriores. La idea: *«con una sola pantalla ves qué sucursal te preocupa y entrás a resolverla»*.

## 4. Guion (≈ 15 minutos)

1. **El problema (1 min).** Cuatro sucursales, cada una con su Excel o su cuaderno: nadie sabe a la vez cuánto se vendió, qué está atrasado ni dónde falta material. No se muestra nada todavía.
2. **Entrar como `direccion@` (1 min).** Pantalla «Elegí tu taller» con las cuatro sucursales. Mostrá que es una sola cuenta con cuatro espacios aislados. Entrá a **Zona 10**.
3. **Todas las sucursales (3 min).** Menú de la cuenta (arriba a la derecha) → **Todas las sucursales**. Totales del grupo arriba; debajo, sucursal por sucursal, de la que más vendió a la que menos. Señalá a Mixco creciendo, a Villa Nueva en rojo (atrasados + capacidad) y a Quetzaltenango con stock bajo. **«Entrar»** salta directo a la sucursal elegida.
4. **Una sucursal por dentro: Villa Nueva (4 min).**
   - *Inicio*: lo urgente del día: pedidos atrasados, materiales bajos y la **carga de la semana**. Villa Nueva tiene programadas ≈ 760 piezas de serigrafía contra ≈ 260 que declaró por semana (casi 3 veces), y ≈ 300 de DTF contra 50. Es el argumento: *«o amplían la capacidad o dejan de aceptar trabajo»*; el sistema se lo dice antes de que se atrasen los pedidos.
   - *Pedidos* (tablero): pedidos por etapa; abrí uno atrasado y mostrá su línea de tiempo, el mockup, el pago y el envío.
   - *Producción*: la agenda por máquina; se ve la sobrecarga.
   - *Reportes*: ventas, técnicas y puntualidad. Contá la causa: capacidad, no demanda.
5. **Entregas (1 min).** Envío propio en la ciudad, transportista con guía hacia el interior (Quetzaltenango), con las siete fases del envío.
6. **Catálogo compartido (2 min).** En cualquier sucursal: Catálogo → **Copiar de otra sucursal**. Elegí Zona 10, revisá la vista previa de lo que se agrega y copiá categorías y servicios (con sus precios y escalas) a otra sucursal: no hay que cargar todo cuatro veces.
7. **Un mismo equipo en varias sucursales (1 min).** Cerrá sesión y entrá como `ventas1.zona10@`: dos sucursales, solo clientes y pedidos, sin producción, inventario ni reportes. Luego `operario1.xela@`: solo los pedidos que tiene asignados, sin precios. Los permisos se validan en el servidor, no solo se esconden botones.
8. **Lo de Crokis (1 min, opcional).** Como `julio@crokis.com` → panel admin: las cuatro sucursales como talleres, el plan Multitaller y su suscripción.
9. **Cierre (1 min).** Qué falta para una cadena (sección 6) y las preguntas de la sección 7.

Atajo si hay poco tiempo: pasos 2, 3 y 4 (Villa Nueva) y el cierre.

## 5. Qué es real y qué está simulado

**Es el sistema real** (el mismo que usaría cualquier taller): login con código en dispositivo nuevo, roles y permisos por sucursal, aislamiento entre sucursales (aplicación y base de datos), pedidos con su flujo completo, producción con capacidad por máquina, inventario, finanzas (cobros, gastos, IVA), entregas, reportes, vista consolidada, copia de catálogo, bitácora de acciones, plan y suscripción.

**Es de prueba:**

- Los nombres y direcciones de las sucursales, las personas, los clientes, los NIT y los precios del catálogo.
- Los pedidos y su historia (cuatro meses, generados con reglas para que la historia sea creíble).
- El cobro del plan: **no hay pasarela de pago**; el flujo es manual (el taller solicita, Crokis confirma) y el comprobante no es una factura FEL.
- Los correos y los WhatsApp: con `MAIL_MAILER=log` el correo no sale; el WhatsApp abre un enlace con el mensaje armado.
- Los transportistas: las fases del envío se mueven a mano; no hay integración con Cargo Expreso, Guatex ni Forza.

## 6. Lo que todavía no hace una cadena (decirlo con franqueza)

| Hoy | Siguiente paso posible |
|---|---|
| Cada sucursal tiene **sus propios clientes**; un cliente que compra en dos no se unifica. | Directorio compartido de clientes del grupo. |
| El inventario es por sucursal; **no hay traslados** entre sucursales. | Traslado de insumos con envío y recepción. |
| «Todas las sucursales» muestra cifras y alertas, **no reportes consolidados** exportables ni comparaciones por técnica entre sucursales. | Reportes del grupo (por técnica, por cliente, por periodo) con exportación. |
| Un pedido se produce en la sucursal que lo recibió; **no se deriva** a otra con más capacidad (Villa Nueva sobrecargada, Zona 10 con holgura). | Derivar pedidos entre sucursales con trazabilidad. |
| **Cobro por sucursal**: cada sucursal es una suscripción. El plan Multitaller (oculto, hasta 5 sucursales) agrupa el precio, pero no hay una factura única. | Facturación consolidada para el grupo. |
| El catálogo se **copia**, no se comparte vivo: cambiar un precio en la matriz no actualiza las demás. | Catálogo central con precios por sucursal. |
| Más de 5 sucursales exige otro plan. | Definirlo según el tamaño de la cadena. |

## 7. Preguntas para la reunión

1. ¿Cuántas sucursales son hoy y cuántas planean? ¿Cómo se llaman y qué técnicas trabaja cada una?
2. ¿Qué sistema o proceso usan ahora (hojas, un ERP, otro software)? ¿Hay datos que migrar (clientes, catálogo)?
3. ¿Los clientes son compartidos entre sucursales? ¿Se derivan pedidos o se producen donde se reciben?
4. ¿Cómo quieren pagar: una suscripción por sucursal o una factura única del grupo? ¿Necesitan factura FEL?
5. ¿Quién ve qué: dueños, gerentes regionales, gerentes de sucursal? ¿Hay roles que no existen hoy?
6. ¿Qué reporte consolidado querrían abrir cada lunes?
7. ¿Usan inventario central o por sucursal? ¿Cómo se trasladan materiales?
8. ¿Facturan con certificador FEL? ¿Cuál?
9. ¿Quieren su marca (logo, colores) en el sistema?

## 8. Cambiar los datos por los reales

Todo el perfil de la demo vive en `database/seeders/DemoVisonDigitalSeeder.php` (constante `SUCURSALES`) y en `database/seeders/VisonDigital/`:

- **Nombres y datos de cada sucursal** (nombre, dirección, teléfonos, horario, técnicas): editar `SUCURSALES`. La clave de cada sucursal (`zona10`, `mixco`…) forma los correos de las cuentas.
- **Número de sucursales:** agregar o quitar entradas de `SUCURSALES` y de `VARIANTES`. El plan Multitaller permite hasta 5; con más hay que subir `limite_talleres` desde Planes.
- **Personas, clientes y catálogo:** `Equipo.php`, `Clientes.php`, `CatalogoCorporativo.php`.
- **La historia (quién crece, quién se atrasa):** `volumen` de cada sucursal (`tendencia`, `sobrecarga`, `uso_de_capacidad`, `atrasados`…). Si se cambian los volúmenes o los perfiles, hay que volver a escoger el número de `VARIANTES` de cada sucursal para que los reportes cuenten la misma historia; `DemoVisonDigitalSeederTest` fija lo que debe seguir cumpliéndose.
- **Logo y colores:** hoy el sistema usa la marca de Crokis. La marca por empresa no está construida; hay que decidir si hace falta.
- Después de cualquier cambio: `php artisan crokis:demo-vison --fresh` y `php artisan test --filter=DemoVison`.
