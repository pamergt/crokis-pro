# Demostración para Visión Digital

Una litografía e imprenta digital con tres tiendas y una planta, mirando Crokis Pro: cada sucursal es un taller aislado, las mismas personas entran a varias con un rol distinto en cada una, y quien dirige ve el grupo completo en una pantalla. La historia que cuentan los datos es una sola: **la Planta Litográfica vende más que nadie y se está ahogando, mientras las tres tiendas crecen con holgura de impresión digital.** Lo que sigue (derivar pedidos de las tiendas a la planta) todavía no existe, y la demostración lo deja a la vista a propósito.

> **Antes de presentar, leé la sección 5.** De Visión Digital solo es público lo que está en su sitio (`visiondigital.com.gt`): la marca, las cuatro direcciones, el teléfono, los nombres de los servicios y tres precios. **Los horarios, los equipos, el resto de los precios, las personas, los clientes y toda la historia de pedidos son inventados.** Sirven para contar la historia; se cambian por los reales apenas se conozcan.

## 1. Dejar la demo lista

Con PostgreSQL arriba y el `.env` apuntando a una base de pruebas (nunca producción: el comando se niega a correr ahí):

```bash
php artisan crokis:demo-vision --fresh   # vacía la base y la recrea con la demo (pide confirmación)
php artisan crokis:demo-vision           # agrega la demo a la base actual (idempotente)
npm run build && php artisan serve
```

- **Corrélo con `--fresh` el mismo día de la presentación, o el día hábil anterior, de lunes a jueves.** Las fechas son relativas al día en que se siembra: así «hoy», «esta semana» y «los últimos 30 días» de los reportes cuadran con lo que se ve. La **carga de la semana** se mide sobre la semana calendario en curso: una demo sembrada el jueves y presentada el lunes siguiente muestra la semana nueva casi vacía. Los detalles, en «Qué cambia según el día en que se siembra» (sección 3).
- Es determinista: con la misma versión del código y el mismo día siempre salen los mismos datos y la misma historia.
- No toca a Mono Branding ni a los demás talleres de `DemoSeeder`; son demos distintas. Para una base solo de Visión Digital, usá una base aparte.
- **Marca.** Cada sucursal queda con el color de la empresa, el magenta `#E3007E`, que pinta todo su espacio de trabajo (no el panel admin ni la pantalla de acceso). El **logo** no está en el repositorio, que es público: si existe el archivo `storage/app/private/demo/visiondigital-logo.png` (git lo ignora), la siembra lo copia al disco público de cada taller y se ve en **Configuración → Perfil**; si no existe, la demo funciona igual y cada sucursal muestra sus iniciales. Si el logo no se ve, falta el enlace público de Laravel (`php artisan storage:link`). Antes de mostrar su marca en una reunión, conviene tener la autorización de la empresa.
- **Fecha de la presentación.** «Ingresos del mes» de Inicio cuenta los cobros del mes calendario: en los primeros días del mes sale casi en cero (y «−100 % contra el mes anterior»). Presentá entre el 8 y el 28 del mes, o evitá esa tarjeta.
- **Dispositivo de confianza.** Un navegador nuevo pide un código de 6 dígitos por correo. Con `MAIL_MAILER=log` el código sale en `storage/logs/laravel.log` (busca el número entre `**`). Entrá una vez con cada cuenta que vayas a usar antes de la reunión: el equipo de los talleres queda de confianza 30 días, el interno 7.
- Para presentar fuera de tu computadora hace falta publicarla (`docs/despliegue.md`) o abrir un túnel hacia `php artisan serve`.

## 2. Cuentas

Contraseña de todas: `CrokisDemo2026`. Son 22 cuentas de la empresa más las dos del equipo de Crokis.

| Cuenta | Rol | Sucursales | Para qué usarla |
|---|---|---|---|
| `direccion@visiondigital.demo` | Dueña / Admin | las 4 | La principal: vista consolidada, reportes, catálogo, plan |
| `regional@visiondigital.demo` | Gerente | Cayalá, Las Majadas y Planta Litográfica | Quien supervisa varias sucursales sin ser dueño (no tiene Vista Hermosa) |
| `gerencia.<sucursal>@visiondigital.demo` | Gerente / Producción | 1 | El día a día de una sucursal (con una sola, no ve «Sucursales») |
| `ventas1.cayala@visiondigital.demo` | Ventas / Recepción | Cayalá y Las Majadas | Una persona, dos sucursales, permisos de ventas en las dos (clientes y pedidos; sin producción, inventario ni reportes) |
| `ventas1.<sucursal>@` · `ventas2.<sucursal>@` | Ventas / Recepción | 1 | Mostrador: clientes, cotizar, crear pedidos; de finanzas, solo los cobros de sus pedidos |
| `operario1.<sucursal>@` · `operario2.<sucursal>@` | Operario | 1 | Solo ve los pedidos que tiene asignados y avanza sus tareas; sin precios ni clientes |
| `julio@crokis.com` | Super-admin (Crokis) | — | Panel admin: talleres, planes, suscripciones, soporte |
| `carlos@crokis.com` | Soporte (Crokis) | — | Panel admin con permisos de soporte |

`<sucursal>` es `cayala`, `majadas`, `vistahermosa` o `planta`. Los nombres de las personas y los correos son inventados.

Las cuatro sucursales son talleres con estos nombres: **Visión Digital · Cayalá**, **Visión Digital · Las Majadas**, **Visión Digital · Vista Hermosa** y **Visión Digital · Planta Litográfica**.

## 3. La historia que cuentan los datos

Cuatro sucursales con carácter propio. Las cifras son las de la siembra del **jueves 3 de diciembre de 2026 al mediodía** (las que fija `DemoVisionDigitalSeederTest`); los otros días salen casi iguales, con las diferencias que se explican más abajo.

| Sucursal | Ventas, últimos 30 días | 30 días anteriores | Variación | Completados | Atrasados | Carga de la semana | Por cobrar | Insumos por reponer |
|---|---|---|---|---|---|---|---|---|
| **Planta Litográfica** | Q 79,272 | Q 90,295 | **−12 %** | 36 (antes 42) | **10** | **116 %** | Q 156,281 | 2 |
| **Cayalá** | Q 35,601 | Q 27,403 | **+30 %** | 57 (antes 46) | 1 | 46 % | Q 31,745 | 0 |
| **Las Majadas** | Q 27,907 | Q 24,071 | **+16 %** | 42 (antes 37) | 1 | 30 % | Q 20,063 | 0 |
| **Vista Hermosa** | Q 15,233 | Q 14,154 | **+8 %** | 28 (antes 25) | 1 | 30 % | Q 4,560 | **4** (uno agotado) |
| **Grupo** | Q 158,013 | Q 155,923 | +1 % | 163 (antes 150) | 13 | — | Q 212,649 | 6 |

- **Planta Litográfica: la desbordada.** Concentra el trabajo pesado (offset, gran formato, acabados y también digital): vende casi lo mismo que las tres tiendas juntas, y es la **única que vende menos que el mes anterior** (−12 %) y que completa menos pedidos. Tiene 10 pedidos atrasados (hasta 9 días) y 30 en producción a la vez. Esta semana tiene programadas ≈ 460 horas de máquina contra ≈ 400 que dan sus equipos (**116 %**), y en offset produce ≈ 12,500 piezas por semana contra las ≈ 10,600 que declaró (**capacidad declarada superada**). Es la que más tiene por cobrar y un ticket abierto a soporte («La carga de la semana no refleja la laminadora nueva»).
- **Cayalá: la que más crece.** Más pedidos, tickets chicos, todo digital. Carga a menos de la mitad.
- **Las Majadas: estable y con todo en orden.** Crece sin sobresaltos. Un cobro quedó pagado de más a propósito, para que haya un caso que revisar.
- **Vista Hermosa: se recupera, y repone insumos.** Cuatro insumos por reponer, uno de ellos agotado, y la impresora láser a color parada en mantenimiento (esperando el fusor nuevo). Produce menos de la mitad de lo que declaró. Un ticket abierto a soporte.
- **El grupo, visto de lejos, se ve plano (+1 %).** Es el punto: *lo que ganan las tiendas lo pierde la planta*, y solo la vista por sucursal lo cuenta. La idea: *«con una sola pantalla ves qué sucursal te preocupa y entrás a resolverla»*.

**Qué cambia según el día en que se siembra.** Las ventas, los completados y los atrasados salen casi iguales de martes a domingo (a lo sumo dos puntos de diferencia en la variación). Lo que se mueve:

- **Lunes:** Cayalá sale en +16 % en vez de +30 % (la ventana de 30 días queda en otro borde). Las demás sucursales no cambian de lado.
- **Carga de la semana de la planta:** de lunes a jueves, entre 108 % y 116 %; de **viernes a domingo baja a ≈ 75 %** (la semana ya casi pasó). Las tiendas van de 10 % a 53 % según el día. En todos los días la planta es la más cargada.

Por eso la regla de la sección 1: sembrá de lunes a jueves y presentá la misma semana.

## 4. Guion (≈ 15 minutos)

El eje: **tres tiendas y una planta, una sola cuenta, la vista consolidada, la planta desbordada contra tiendas con holgura, y «derivar pedidos a la planta» como lo que sigue.**

1. **El problema (1 min).** Tres tiendas que atienden mostrador y una planta que produce lo pesado. Preguntá cómo pasa hoy un trabajo de la tienda a la planta y cómo sabe cada quien cuánto se vendió, qué está atrasado y dónde falta material. No se muestra nada todavía.
2. **Entrar como `direccion@` (1 min).** Pantalla «Elegí tu taller» con las cuatro sucursales, ya con el magenta de la empresa. Mostrá que es una sola cuenta con cuatro espacios aislados. Entrá a **Cayalá**.
3. **Todas las sucursales (3 min).** Menú de la cuenta (arriba a la derecha) → **Todas las sucursales**. Totales del grupo arriba (casi planos); debajo, sucursal por sucursal, de la que más vendió a la que menos. Señalá a la **Planta** arriba, en rojo: la que más vende, la única que cae (−12 %), con 10 atrasados y la carga en 116 %. Luego las tres tiendas creciendo (Cayalá +30 %, Las Majadas +16 %, Vista Hermosa +8 %) y a Vista Hermosa con stock bajo. **«Entrar»** salta directo a la sucursal elegida.
4. **La planta por dentro (4 min).** Entrá a la Planta Litográfica.
   - *Inicio*: lo urgente del día: pedidos atrasados, materiales bajos y la **carga de la semana**. Se pasa de las horas que dan las máquinas (≈ 460 h contra ≈ 400 h) y en offset produce más de lo que declaró. Es el argumento: *«o amplían la capacidad o dejan de aceptar trabajo»*; el sistema se lo dice antes de que se atrasen los pedidos.
   - *Pedidos* (tablero): treinta pedidos en producción; abrí uno atrasado y mostrá su línea de tiempo, el mockup, el pago y el envío.
   - *Producción* y *Máquinas*: la agenda por máquina y las máquinas de la planta (prensas offset de 4 y de 2 colores, procesadora de planchas, plotters, impresora UV, guillotina, laminadora, troqueladora, foil, plegadora, encuadernadora). Se ve la sobrecarga en el offset y en los acabados.
   - *Reportes*: ventas en caída y puntualidad. Contá la causa: capacidad, no demanda.
5. **Una tienda con holgura: Cayalá (2 min).** Cambiá de sucursal. Impresión digital y acabados de mostrador, carga a menos de la mitad, apenas un atrasado, ventas arriba. Mostrá su Producción: horas de impresora digital, láser y laminadora sin usar. Después, **Vista Hermosa** en una frase: holgura y la láser en mantenimiento; el **Inventario** es donde se ve lo que hay que reponer.
6. **Lo que sigue: derivar pedidos a la planta (2 min).** Volvé a la pantalla consolidada y juntá las dos puntas: la planta ahogada y las tiendas con horas libres de digital y acabados. Hoy un pedido se produce en la sucursal que lo recibió; no hay forma de mandarlo a otra con más capacidad y seguirlo de vuelta. Preguntá si es lo primero que necesitan. *(Es lo que la demostración no puede hacer y lo que la historia pide a gritos.)*
7. **Un mismo equipo en varias sucursales (1 min).** Cerrá sesión y entrá como `ventas1.cayala@`: dos sucursales (Cayalá y Las Majadas), solo clientes y pedidos, sin producción, inventario ni reportes. Luego `operario1.planta@`: solo los pedidos que tiene asignados, sin precios. Los permisos se validan en el servidor, no solo se esconden botones.
8. **Catálogo compartido (1 min).** En una tienda: Catálogo → **Copiar de otra sucursal**. Elegí la Planta, revisá la vista previa de lo que se agrega y copiá categorías y servicios (con sus precios y escalas): no hay que cargar el catálogo cuatro veces. La Planta tiene 38 servicios (offset, gran formato y acabados además del digital) y las tiendas 18 o 19.
9. **Lo de Crokis (1 min, opcional) y cierre (1 min).** Como `julio@crokis.com` → panel admin: las cuatro sucursales como talleres, el plan Multitaller y su suscripción (los precios que muestra, Q 599 por sucursal, son los del diseño y no la propuesta de cobro: si preguntan, la propuesta está en `docs/modelo-de-cobro.md` y sigue pendiente de decisión). Cerrá con lo que falta para una cadena (sección 6) y las preguntas de la sección 7.

Atajo si hay poco tiempo: pasos 2, 3, 4 y 6.

## 5. Qué es real, qué es público y qué es supuesto

**Es el sistema real** (el mismo que usaría cualquier taller): login con código en dispositivo nuevo, roles y permisos por sucursal, aislamiento entre sucursales (aplicación y base de datos), pedidos con su flujo completo, producción con capacidad por máquina, inventario, finanzas (cobros, gastos, IVA), entregas, reportes, vista consolidada, copia de catálogo, bitácora de acciones, plan y suscripción.

**Público (del sitio de la empresa, usado tal cual):**

- La marca «Visión Digital · Tu punto de impresión», el magenta `#E3007E` y el logo.
- El teléfono y el WhatsApp de todas las sucursales: 2320 3000.
- Las cuatro direcciones: Cayalá (Boulevard Rafael Landívar 10-05, local A1, zona 16), Las Majadas (Diagonal 12 25-85, Parque Comercial Las Majadas, local 11-12, zona 11), Vista Hermosa (2a calle 17-88, zona 15 Vista Hermosa II, CC. Pacific Vista Hermosa) y la Planta Litográfica (Calzada Atanasio Tzul 47-05, zona 12).
- Los **nombres de los servicios** que anuncian: tarjetas de presentación, volantes, hojas membretadas, bifoliares y trifoliares, afiches, menús, currículums, fotocopias, papel fotográfico, photobooks, stickers, etiquetas, tarjetas PVC, blocks de notas, calendarios, agendas, entradas, laminados, impresión con foil, acabados holográficos, tarjetas troqueladas, cajas para alimentos, cajas con foil, empaques para productos, portavasos, organizadores y planos.
- **Tres precios:** 100 tarjetas de presentación por Q 75 (75 centavos la pieza en la escala de 100), stickers cuadrados y redondos a Q 25 y el photobook de 25 hojas a Q 500. También la compra mínima de Q 50, que aparece como límite del digital.

**Supuesto, inventado para la demo (confirmar con la empresa):**

| Qué | Cómo está en la demo |
|---|---|
| **Horarios** | Tiendas de lunes a sábado de 9:00 a 19:00; planta de lunes a viernes de 7:30 a 17:30 y sábado de 8:00 a 12:00; domingo cerrado. |
| **Equipos y capacidad** | Máquinas de nombres genéricos (sin marcas), con piezas por hora, horas por semana y fichas técnicas creíbles para una imprenta: la planta con prensas offset, CTP, plotters, UV y acabados; las tiendas con impresora digital, láser, fotocopiadora, guillotina, laminadora y encuadernadora. Cuál tienda produce qué es un supuesto. |
| **Precios** | Todos, salvo los tres públicos. Las escalas por cantidad son inventadas. |
| **Personas y correos** | Nombres inventados, correos `@visiondigital.demo`, teléfonos de celular generados. |
| **Clientes** | Negocios ficticios del rubro (restaurantes, clínicas, colegios, bufetes, inmobiliarias, cafés, cooperativas…), con NIT generados; diez de ellos son cadenas que compran en varias sucursales. |
| **Pedidos, cobros y gastos** | Cuatro meses de pedidos y tres de gastos generados con reglas para que la historia sea creíble; los proveedores, el alquiler y los montos de gastos son inventados. |
| **Volúmenes y la historia de ventas** | Todo lo de la sección 3. |
| **Inventario** | Insumos típicos de imprenta (papel, planchas, tintas, tóner, laminado, foil, vinil, lona, PVC) con cantidades inventadas. |

**Simulado:**

- El cobro del plan: **no hay pasarela de pago**; el flujo es manual (el taller solicita, Crokis confirma) y el comprobante no es una factura FEL.
- Los correos y los WhatsApp: con `MAIL_MAILER=log` el correo no sale; el WhatsApp abre un enlace con el mensaje armado.
- Los transportistas: las fases del envío se mueven a mano; no hay integración con Cargo Expreso, Guatex ni Forza.

## 6. Lo que todavía no hace una cadena (decirlo con franqueza)

| Hoy | Siguiente paso posible |
|---|---|
| Un pedido se produce en la sucursal que lo recibió; **no se deriva** a otra con más capacidad (la planta sobrecargada y las tiendas con horas libres). **Es lo primero que va a pedir una empresa así.** | Derivar pedidos de una tienda a la planta, con seguimiento de vuelta y entrega en la tienda de origen. |
| Cada sucursal tiene **sus propios clientes**; un cliente que compra en dos no se unifica. | Directorio compartido de clientes del grupo. |
| El inventario es por sucursal; **no hay traslados** entre sucursales (papel, planchas, tóner). | Traslado de insumos con envío y recepción. |
| «Todas las sucursales» muestra cifras y alertas, **no reportes consolidados** exportables ni comparaciones por técnica entre sucursales. | Reportes del grupo (por técnica, por cliente, por periodo) con exportación. |
| **Cobro por sucursal**: cada sucursal es una suscripción. El plan Multitaller (oculto, hasta 5 sucursales) agrupa el precio, pero no hay una factura única (`docs/modelo-de-cobro.md`). | Facturación consolidada para el grupo. |
| El catálogo se **copia**, no se comparte vivo: cambiar un precio en la planta no actualiza las tiendas. | Catálogo central con precios por sucursal. |
| Más de 5 sucursales exige otro plan. | Definirlo según el tamaño de la cadena. |

Lo que de la imprenta todavía no está modelado (la demo lo resuelve como puede):

- **Cotización de imprenta**: no hay cálculo por pliego, imposición, número de tintas, plancha ni costo de arranque; el precio es por pieza con escalas por cantidad.
- **Tipo de producto**: todos los servicios van como «material impreso», sin tallas; es el tipo que la plataforma sugiere al crear un servicio en una categoría de offset, digital, gran formato o acabados. No distingue entre un volante y un afiche: la medida y el papel viajan como características del pedido.
- **Insumos**: el papel y la cartulina tienen su categoría («Papel y cartulina»); las planchas y los demás materiales van en «Consumibles». El papel se cuenta por resma o paquete en «unidades», con el nombre diciendo cómo viene empacado.
- **Tarjetas PVC**: no hay un tipo de máquina de impresión de tarjetas; se producen en la impresora digital de producción.
- **Librería, tienda en línea y «pachones»**: la venta de útiles al detalle, su tienda en línea y los pachones no están en la demo; Crokis hace producción por pedido, no punto de venta.

## 7. Preguntas para la reunión

1. ¿Cómo pasa hoy un trabajo de una tienda a la planta (llamada, WhatsApp, correo, un sistema)? ¿Quién decide dónde se produce?
2. ¿Qué produce cada tienda en el local y qué manda a la planta? ¿Cuáles son los horarios reales?
3. ¿Qué sistema o proceso usan ahora (hojas, un ERP, un punto de venta, otro software)? ¿Hay datos que migrar (clientes, catálogo)?
4. ¿Los clientes son compartidos entre sucursales? ¿Quién cotiza: la tienda o la planta?
5. ¿Cómo quieren pagar: una suscripción por sucursal o una factura única del grupo? ¿Necesitan factura FEL?
6. ¿Quién ve qué: dueños, gerentes regionales, gerentes de sucursal? ¿Hay roles que no existen hoy?
7. ¿Qué reporte consolidado querrían abrir cada lunes?
8. ¿Usan inventario central (papel, planchas) o por sucursal? ¿Cómo se trasladan materiales?
9. ¿La librería y la tienda en línea entran en el alcance, o solo la imprenta?
10. ¿Facturan con certificador FEL? ¿Cuál?
11. ¿Les sirve ver su marca (logo y colores) en el sistema? ¿Autorizan usarla en la demostración?

## 8. Cambiar los datos por los reales

Todo el perfil de la demo vive en `database/seeders/DemoVisionDigitalSeeder.php` (constante `SUCURSALES`) y en `database/seeders/VisionDigital/`:

- **Nombres y datos de cada sucursal** (nombre, dirección, teléfonos, horario, técnicas, jornada): editar `SUCURSALES`. La clave de cada sucursal (`cayala`, `majadas`, `vistahermosa`, `planta`) forma los correos de las cuentas.
- **Número de sucursales:** agregar o quitar entradas de `SUCURSALES` y de `VARIANTES`, y sus personas en `Equipo.php` y sus máquinas, insumos y clientes (`Planta.php`, `Existencias.php`, `Clientes.php`). El plan Multitaller permite hasta 5; con más hay que subir `limite_talleres` desde Planes.
- **Máquinas y capacidad:** `Planta.php` (`MAQUINAS`). Los tipos y las cuatro especificaciones de cada uno salen de `TiposDeMaquina`.
- **Catálogo y precios:** `CatalogoCorporativo.php` (`CATEGORIAS` y `SERVICIOS`). Una sucursal ofrece un servicio si trabaja su técnica y tiene la máquina en que se produce.
- **Personas, clientes, inventario, gastos:** `Equipo.php`, `Clientes.php`, `Existencias.php`, `Gastos.php`.
- **Marca:** `COLOR_DE_MARCA` y `LOGO_DE_LA_DEMO` en el seeder (el logo va en `storage/app/private/demo/visiondigital-logo.png`, nunca en el repositorio).
- **La historia (quién crece, quién se atrasa):** `volumen` de cada sucursal: los pedidos entregados en cada uno de los últimos cuatro meses (`entregados`; el último es la ventana de 30 días de los reportes y define la variación), los que están en curso, `atrasados`, `sobrecarga`, `uso_de_capacidad`, `puntualidad`, `gastos`… Cada sucursal tiene su propio azar, `Azar("visiondigital|{clave}|v{VARIANTE}")`, y la constante `VARIANTES` fija cuál: hoy `cayala` 450, `majadas` 453, `vistahermosa` 117 y `planta` 288. Si se cambian los volúmenes, los perfiles o el vocabulario, el resultado cambia y hay que **volver a escoger** la variante de cada sucursal: probar varias, sembrar una base aparte con `--fresh` y mirar «Todas las sucursales» (variación de ventas, completados, atrasados y carga), hasta que cada una cuente de nuevo su historia, y comprobarlo de lunes a jueves. `DemoVisionDigitalSeederTest::test_la_historia_se_ve_en_la_vista_consolidada` fija los rangos que deben seguir cumpliéndose.
- Después de cualquier cambio: `php artisan crokis:demo-vision --fresh` y `php artisan test --filter=DemoVision`.
