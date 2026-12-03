# Crokis Pro: contexto del sistema para Claude Code

Documento de referencia para construir la plataforma. Describe qué es el producto, quién lo usa, qué hace cada módulo, las reglas de negocio y los flujos. Los prototipos HTML del proyecto (archivos `Crokis Pro - *.dc.html` y `Crokis Admin - *.dc.html`) son la referencia visual y de comportamiento. Cuando este documento y un prototipo discrepen en un detalle, se confirma con el equipo antes de decidir.

---

## 1. Qué es Crokis Pro

SaaS B2B en español (Guatemala, moneda Quetzal) para **talleres de producción de personalización textil y promocional**: serigrafía, bordado, sublimación, vinil, transfer. El taller gestiona pedidos, producción, inventario, clientes, entregas y finanzas en un solo lugar.

**Alcance, importante:**
- Crokis maneja **solo la producción propia del taller**.
- **No hay marketplace**, ni comisiones, ni plataforma de intermediación entre clientes y talleres.
- Los clientes del taller son **registros internos** del taller (CRM ligero). No inician sesión en el sistema.
- Crokis se monetiza únicamente con **suscripciones** que paga cada taller.

Dos aplicaciones en un mismo producto:
1. **Workspace del taller** (lo usa el taller, multi-tenant).
2. **Panel de administración Crokis** (lo usa el equipo interno de Crokis para operar la plataforma).

---

## 2. Tipos de usuario

### 2.1 Usuarios del taller (workspace)
Cada taller (tenant) tiene sus propios usuarios. Cuatro roles:

| Rol | Puede | No puede |
|---|---|---|
| **Dueño / Admin** | Todo: configuración, usuarios, facturación y plan, todos los pedidos | Sin restricciones |
| **Gerente / Producción** | Pedidos, producción, clientes, inventario | Ver facturación, administrar usuarios |
| **Ventas / Recepción** | Crear y seguir pedidos, clientes, cotizaciones | Producción interna, finanzas, configuración |
| **Operario** | Ver y avanzar sus tareas de producción | Todo lo demás |

Reglas:
- Solo el **Dueño** cambia roles y ve **Plan y facturación**.
- Un usuario no puede cambiar su propio rol ni desactivarse a sí mismo.
- Estados de usuario: `activo`, `pendiente` (invitación enviada, acciones: Reenviar), `desactivado` (acción: Reactivar).
- Se invita por correo eligiendo rol. La invitación lleva a **Activar cuenta** (crear contraseña).
- Cada usuario tiene **Mi cuenta** (perfil, cambiar contraseña, preferencias).
- Un taller puede tener varias personas con acceso, un solo Dueño principal.

### 2.2 Usuarios internos de Crokis (panel admin)
Equipo de Crokis. Gestionan talleres, soporte, planes y configuración global. Roles internos administrados en la pantalla **Usuarios internos** (por ejemplo: administrador, soporte, finanzas/ventas). Los permisos se aplican por rol igual que en el taller: soporte ve talleres y tickets, solo administradores tocan planes, feature flags y configuración global. Confirmar la matriz exacta contra la pantalla `Crokis Admin - Usuarios internos`.

Los dos mundos son sesiones separadas. Un usuario de taller nunca ve el admin y viceversa. Ambos entran por el mismo login; el rol decide a dónde redirige.

---

## 3. Autenticación y alta

Pantallas: Login, Recuperar contraseña, Activar cuenta, Onboarding, Estados y errores, Página legal.

Flujos:
- **Login** con correo y contraseña. Redirige a Workspace (taller) o Dashboard (admin).
- **Recuperar contraseña**: correo, enlace, nueva contraseña.
- **Activar cuenta**: el usuario invitado llega por correo y crea su contraseña.
- **Onboarding** del taller nuevo: perfil del taller, máquinas, categorías y servicios iniciales, primer pedido.
- **Cambiar contraseña**: atajo directo desde el menú de usuario de la topbar.
- **Estados y errores**: 404, sin permiso, sesión vencida, sin conexión, mantenimiento.
- **Página legal**: términos y privacidad.

---

## 4. Workspace del taller

Shell compartido en todas las pantallas: **sidebar** (navegación por módulo, Configuración y Ayuda al pie) y **topbar** (búsqueda, **campana de notificaciones**, **menú de usuario** con Mi cuenta, Cambiar contraseña y Salir). Versión escritorio y móvil.

Todo botón y menú navega a su pantalla real. Cada lista tiene cuatro estados que se deben implementar: **con datos, cargando (skeleton), vacío y error**.

### 4.1 Inicio
Resumen del día: pedidos por entregar hoy, atrasados, producción en curso, alertas de inventario, accesos rápidos (crear pedido, ver calendario).

### 4.2 Pedidos
Pestañas internas: **Lista**, **Tablero**, **Entregas**, más **Detalle** y **Crear**.

**Estados del pedido (en orden):**
1. `Recibido`
2. `Cotizado / Aprobado`
3. `En producción`
4. `Listo`
5. `Listo para entregar`
6. `Entregado en taller`

**Forma de entrega** (se define al crear el pedido):
- **Recoge en taller**: el flujo termina en `Entregado en taller`. No pasa a Entregas.
- **Domicilio**: al llegar a `Listo para entregar` entra a la pestaña **Entregas**.

**Lista:** tabla con número (`PD-1042`), cliente, producto, técnica, cantidad, fecha de entrega, estado. Filtros por estado y rango (todos, hoy, atrasados), búsqueda. Fechas vencidas en rojo.

**Tablero:** kanban por estado, arrastrar tarjetas entre columnas cambia el estado.

**Detalle:** datos del cliente, producto, técnica, cantidad, tallas, fecha, mockup para aprobación (estados del mockup), historial, acciones según estado (aprobar, pasar a producción, marcar listo, registrar guía).

**Crear pedido:** cliente (existente o nuevo), producto/servicio del catálogo, técnica, cantidad y tallas, arte, fecha, forma de entrega, precio.

**Entregas (solo pedidos a domicilio):** tablero manual de **siete fases**:
`Por empacar` → `Empacado` → `Guía generada` → `Recolectado` → `En tránsito` → `Entregado` → `Devuelto o rechazado`.
- Las fases se mueven **manualmente** (arrastrar o elegir la fase). No hay integración con transportistas.
- Dos modos de envío:
  - **Mensajero propio** (entrega local): se registra quién lo lleva y el costo.
  - **Envío nacional**: con transportista (Cargo Expreso, Forza, Guatex); requiere número de guía.
- Los **transportistas salen de una lista global** administrada por Crokis Admin (Configuración > Transportistas). Opciones actuales: Cargo Expreso, Forza Delivery, Guatex, Mensajero propio, Moto (Uber / PedidosYa).
- Botón "Registrar guía" o "Ver envío" según si ya existe guía.

### 4.3 Producción
Pestañas: **Calendario**, **Máquinas**, **Carga**.
- **Calendario:** pedidos aprobados programados por día y máquina; detecta atrasos.
- **Máquinas:** estado de cada máquina y qué trabajo tiene asignado.
- **Carga:** ocupación vs. capacidad por máquina y día, para decidir si se acepta un pedido con cierta fecha.

### 4.4 Catálogo
Lo que el taller vende.
- **Categorías** de servicio (por ejemplo: camisas, gorras, toallas).
- **Servicios**: heredan las **características de su categoría**, nunca al revés. La categoría define qué atributos existen (tallas, colores, técnicas, mínimos); el servicio los hereda y los afina.
- Precios por servicio con la máscara de dinero (ver sección 7).

### 4.5 Máquinas y capacidad
CRUD de máquinas (tipo de técnica, nombre, capacidad por turno/hora, horario). Es la base de cálculo de **Producción > Carga** y de la fecha de entrega sugerida.

### 4.6 Inventario
Insumos y prendas en blanco: stock, mínimo, alertas de bajo stock, movimientos (entrada, consumo por pedido, ajuste), proveedor.

### 4.7 Clientes
Directorio interno: datos de contacto, historial de pedidos, saldo pendiente. Se crea desde Crear pedido o desde aquí.

### 4.8 Finanzas
Ingresos por pedido, anticipos, saldos por cobrar, gastos básicos. Visible según rol (no para Operario; Ventas solo lo de sus pedidos).

### 4.9 Reportes
Ventas por periodo, pedidos por estado y técnica, cumplimiento de fechas, uso de capacidad, clientes top. Reportes completos solo en plan Pro.

### 4.10 Configuración (taller)
Subsecciones: **Perfil del taller** (nombre, dirección, radio de entrega y zonas, teléfono, WhatsApp, correo, horarios), **Usuarios y roles**, **Plan y facturación** (solo Dueño), **Preferencias** (moneda Quetzal GTQ, IVA 12% incluido o no, formato de fecha DD/MM/AAAA, número 1,234.56, zona GMT-6, plantillas de textos).

### 4.11 Mi cuenta y Ayuda
- **Mi cuenta:** datos personales, contraseña, preferencias.
- **Ayuda:** guías, preguntas frecuentes, contacto a soporte.

---

## 5. Panel de administración Crokis

Mismo estilo de shell (sidebar + topbar con campana y menú de usuario).

- **Dashboard:** talleres activos, suscripciones, ingresos recurrentes, tickets abiertos, altas recientes.
- **Talleres:** lista, **detalle** (datos, usuarios, plan, uso, historial) y **capacidad** (uso de recursos del taller). Acciones: suspender, reactivar, cambiar plan.
- **Soporte:** bandeja de tickets de talleres, asignación, estados, respuesta.
- **Usuarios internos:** alta, rol y desactivación del equipo Crokis.
- **Planes:** tres pestañas.
  - *Planes:* nombre, descripción, precio mensual y anual, límites, visible u oculto.
  - *Cupones:* código, tipo (porcentaje, meses gratis, monto fijo), vigencia, límite de usos, planes a los que aplica, activo.
  - *Suscripciones:* qué taller tiene qué plan, estado, renovación.
- **Configuración:**
  - *General.*
  - *Correos:* plantillas de correo transaccional.
  - *Feature flags:* activar funciones por plan o por taller.
  - *Auditoría:* bitácora de acciones sensibles.
  - *Transportistas:* **lista global** que consumen todos los talleres en Entregas.

### Planes vigentes (datos de ejemplo del prototipo)
| Plan | Mensual | Anual | Notas |
|---|---|---|---|
| Gratis | Q 0 | Q 0 | Con límites de uso |
| Crokis Pro · Taller | Q 349 | Q 3,490 | Usuarios, pedidos y máquinas ilimitados; reportes completos |
| Crokis Pro · Multitaller | Q 599 | Q 5,990 | Hasta 5 talleres, reportes consolidados; oculto por ahora |

Los límites del plan Gratis son los que define el admin en Planes; el workspace los lee y bloquea o invita a mejorar el plan al llegar al límite.

---

## 6. Flujos principales

**A. Alta de un taller:** registro → onboarding → configura perfil, máquinas, catálogo → invita usuarios → crea primer pedido.

**B. Vida de un pedido:**
1. Ventas crea el pedido (cliente, servicio, cantidad, fecha, forma de entrega) → `Recibido`.
2. Se cotiza, el cliente aprueba el mockup → `Cotizado / Aprobado`.
3. Producción lo programa en el calendario según capacidad → `En producción`.
4. Operario termina → `Listo`.
5. Se empaca/prepara → `Listo para entregar`.
6. Rama por forma de entrega:
   - **Recoge en taller:** el cliente llega → `Entregado en taller`. Fin.
   - **Domicilio:** aparece en Entregas → fases manuales hasta `Entregado` (o `Devuelto o rechazado`).
7. Finanzas registra cobros; el inventario descuenta consumo.

**C. Entrega a domicilio:** pedido `Listo para entregar` → Entregas, fase `Por empacar` → elegir modo (mensajero propio o nacional) → si es nacional elegir transportista de la lista global y registrar guía → mover fases hasta cierre.

**D. Invitar un usuario:** Configuración > Usuarios > Invitar (correo + rol) → usuario `pendiente` → recibe correo → Activar cuenta → `activo`.

**E. Suscripción:** el taller en plan Gratis ve Plan y facturación → elige plan y ciclo → aplica cupón opcional → paga → el admin lo ve en Suscripciones.

**F. Soporte:** el taller escribe desde Ayuda → ticket en Admin > Soporte → respuesta por correo y notificación en la campana.

---

## 7. Reglas transversales

- **Idioma:** español de Guatemala; tono de "vos" en textos de interfaz (ejemplos: "Revisalo", "Registrás quién lo lleva"). Fechas `DD/MM/AAAA`, textos de fecha como "Hoy", "Mañana", "Venció el 8 sep".
- **Dinero:** moneda Quetzal, prefijo `Q`. **Máscara de centavos primero** en todo input de monto: se escribe `1` y muestra `Q 0.01`; `150` muestra `Q 1.50`; `15000` muestra `Q 150.00`. Se guarda como entero en centavos. Aplica a precios, anticipos, costos de envío, cupones de monto fijo y planes.
- **IVA:** 12%, configurable si los precios lo incluyen.
- **Multi-tenant:** todo dato del taller está aislado por taller. Solo el admin Crokis cruza talleres.
- **Permisos:** se validan en el backend, no solo ocultando UI. El menú oculta lo que el rol no puede ver.
- **Estados de UI:** toda pantalla de datos contempla cargando, vacío, error y con datos.
- **Notificaciones:** campana en topbar (pedido atrasado, stock bajo, invitación aceptada, respuesta de soporte).
- **Responsivo:** escritorio y móvil. Tap targets mínimos de 44 px. Móvil usa etiquetas cortas de estado (por ejemplo "Aprobado", "Listo p/ entregar").
- **Accesibilidad:** contraste AA, foco visible, etiquetas en inputs, botones tipo `button` o `role="button"` con teclado.
- **Auditoría:** acciones sensibles (cambio de rol, suspensión, cambio de plan, flags) quedan en bitácora.
- **Sin integraciones externas por ahora:** transportistas, pagos y correo se tratan como manuales o simulados en la primera versión. Pagos de suscripción: definir pasarela en una fase posterior.

---

## 8. Modelo de datos sugerido

- `Taller` (id, nombre, perfil, plan, estado)
- `Usuario` (id, taller_id nullable, nombre, correo, rol, estado) con `tipo`: taller o interno
- `Cliente` (taller_id, contacto, notas)
- `Categoria` (taller_id, nombre, características)
- `Servicio` (categoria_id, nombre, precio_centavos, técnica, hereda características)
- `Maquina` (taller_id, técnica, capacidad, horario)
- `Pedido` (taller_id, número `PD-####`, cliente_id, estado, forma_entrega, fecha_entrega, total_centavos)
- `PedidoItem` (pedido_id, servicio_id, cantidad, tallas, arte)
- `Mockup` (pedido_id, estado)
- `ProgramacionProduccion` (pedido_id, maquina_id, fecha, horas)
- `Envio` (pedido_id, modo, transportista_id, guia, fase, costo_centavos)
- `Transportista` (global: nombre, activo)
- `ItemInventario` y `MovimientoInventario`
- `Pago` y `Gasto` (centavos)
- `Plan`, `Cupon`, `Suscripcion`
- `TicketSoporte` y `MensajeTicket`
- `FeatureFlag`, `PlantillaCorreo`, `RegistroAuditoria`, `Notificacion`

Las transiciones de estado de Pedido y fases de Envío se validan en servidor.

---

## 9. Mapa de pantallas (30 en total)

**Acceso (7):** Login interactivo, Autenticación, Recuperar contraseña, Activar cuenta, Onboarding, Estados y errores, Página legal.

**Workspace del taller (12):** Workspace/Inicio, Pedidos (lista, tablero, detalle, entregas), Producción (calendario, máquinas, carga), Catálogo, Máquinas y capacidad, Inventario, Clientes, Finanzas, Reportes, Configuración, Mi cuenta, Ayuda.

**Admin (6 archivos):** Dashboard, Talleres (lista, detalle, capacidad), Soporte, Usuarios internos, Planes (planes, cupones, suscripciones), Configuración (general, correos, feature flags, auditoría, transportistas).

Archivos: cada `.dc.html` es un componente con props `pantalla` (sub-vista), `estado` (`conDatos`, `cargando`, `vacio`, `error`) y `vista` (`Escritorio` o `Móvil`).

---

## 10. Lineamientos visuales

- Estilo limpio, claro, con aire. Paleta de los prototipos del workspace: **teal `#0E7480`** como primario, tinta `#12333A`, texto secundario `#667A7E`, bordes `#E3EAEA`, superficies `#F4F8F8` y `#F9FCFC`.
- Semánticos: verde `#2E9E6B` (listo, entregado), ámbar `#F3A712` (pendiente, tránsito), coral `#FF5A3C` (devuelto, alerta), rojo `#E5484D` (atrasado, error).
- Estados como píldoras redondeadas con fondo tenue y texto oscuro.
- Tarjetas con borde 1 px, radio 12 a 16 px; modales con velo oscuro; inputs de 40 a 48 px de alto.
- Iconos de trazo (stroke 1.85 a 2 px, bordes redondeados).
- Logo del producto en versión blanca (sobre fondo oscuro) y teal (sobre claro), en `assets/`.
- Cifras en tabular-nums.

---

## 11. Orden de construcción recomendado

1. Base: auth, multi-tenant, roles y permisos, shell (sidebar, topbar, notificaciones).
2. Configuración del taller: perfil, usuarios e invitaciones, preferencias.
3. Catálogo (categorías y servicios con herencia), clientes, máquinas.
4. Pedidos: crear, lista, detalle, tablero con máquina de estados.
5. Producción: calendario y carga de capacidad.
6. Entregas: fases manuales, transportistas globales.
7. Inventario, finanzas, reportes.
8. Admin: talleres, planes y cupones, suscripciones, soporte, flags, auditoría, transportistas.
9. Facturación del plan y límites por plan.

## 12. Preguntas abiertas
- Pasarela de pago de suscripciones.
- Matriz exacta de permisos de roles internos de Crokis.
- Límites concretos del plan Gratis.
- Si Operario inicia sesión en móvil con vista reducida de tareas.

---

## 13. Stack y entorno local

Ver [`README.md`](../README.md) (puesta en marcha) y [`CLAUDE.md`](../CLAUDE.md) (convenciones). Las decisiones de la sección siguiente reemplazan lo que este documento decía originalmente sobre el stack.

## 14. Decisiones tomadas al construir (diciembre 2026)

Estas decisiones se tomaron con el dueño del producto y **prevalecen** sobre el resto del documento donde haya diferencia:

- **Base de datos:** PostgreSQL (no MySQL), organizada en un esquema por dominio (`seguridad`, `plataforma`, `ventas`…). Aislamiento entre talleres por `taller_id` con scope global de Eloquent y Row-Level Security de PostgreSQL.
- **Stack:** Laravel 13, Livewire 4, Tailwind CSS 4.
- **Idioma del código:** dominio en español (tablas, modelos, componentes); lo propio del framework en inglés.
- **Login tokenizado:** token de sesión hasheado en la base y revocable por dispositivo; código de 6 dígitos por correo solo cuando el dispositivo es nuevo; dispositivos de confianza por 30 días (7 para el equipo interno).
- **Roles:** los seis del diseño (cuatro de taller, dos internos), cada uno como conjunto de permisos guardado en la base.
- **Varios talleres por persona:** una persona puede pertenecer a varios talleres con un rol en cada uno (`seguridad.membresias`), y elige con cuál trabajar en «Elegí tu taller». Reemplaza el `taller_id` único por usuario de la sección 8.
- **Entrega por fases:** primero base, acceso, shell, Inicio, Configuración del taller, Mi cuenta y Usuarios internos; después los módulos en el orden de la sección 11.

- **Entrar como este taller:** sesión de impersonación de 60 minutos duros, con motivo obligatorio, aviso al dueño, banner permanente y bitácora a nombre de quien del equipo interno está detrás. Mientras dura no se cambian credenciales ni equipo y no se cambia de taller.
- **Límites del plan:** usuarios y máquinas se frenan donde se agregan; los pedidos del mes, al registrar un pedido o confirmar un borrador (los borradores no cuentan). Un límite vacío es «sin límite».
- **Saldo de un cliente:** sale de la misma fuente que Finanzas: lo abonado de un pedido nunca pasa de su total.
- **Asistente de alta:** el dueño de un taller recién activado entra al asistente desde Inicio; «Terminar después» lo deja trabajar esa sesión.

### Decisiones de producto: flujo y funcionalidad (diciembre 2026)

Tomadas al revisar los flujos A–F de la sección 6 contra lo construido:

- **Programar es mandar a producción (flujo B).** Programar un pedido aprobado en el calendario lo pasa a «En producción». La asignación automática salta los pedidos que todavía esperan su mockup y lo avisa.
- **El mockup se exige cuando el servicio lo pide.** Un servicio con «Requiere mockup» no entra a producción sin un mockup aprobado por el cliente; los demás sí. El mensaje dice cómo resolverlo, incluso quitar la casilla del servicio.
- **Fecha de entrega sugerida con la carga real.** Al crear un pedido, la fecha parte de la capacidad del taller (máquinas, horario y lo ya programado) y se recalcula con la cantidad hasta que alguien elige una. Sin datos para estimarla, vale los días de producción del servicio.
- **Avisos del paso del tiempo.** Un comando diario (07:00 de Guatemala) avisa a la campana y al correo dos días antes de la fecha de entrega y cuando un pedido se atrasa (recordatorio cada 3 días, con tope). Un aviso por persona y pedido; con más de 3 del mismo tipo, un resumen. Por vencer y atrasado comparten la preferencia «Pedido próximo a vencer» de Mi cuenta.
- **Pagos manuales en la primera versión.** Sin pasarela, el taller pide el cambio de plan (con cupón opcional) y Crokis confirma el pago a mano desde Planes → Suscripciones. El plan vigente no cambia hasta esa confirmación, solo el Dueño puede pedirlo y hay una solicitud abierta por taller (una solicitud reserva el uso del cupón y se consume al activarla). Los datos para pagar se piden desde Ayuda: el sistema no guarda datos bancarios. Bajar a Gratis solo se permite si el uso actual cabe en sus límites.
- **Ciclo de la suscripción.** Cada mañana (06:30 de Guatemala) un comando renueva lo que toca: al llegar el próximo cobro genera la factura pendiente (correlativo `CRK-000123`, con IVA del 12 % y descuento de cupón) y la suscripción pasa a «Pago pendiente»; al terminar la prueba de 30 días hace lo mismo con el primer cobro; 3 días antes avisa de la renovación. Nunca toca el plan Gratis, las cortesías ni los talleres suspendidos. Al confirmar el pago a mano, la suscripción vuelve a «Al día» y el próximo cobro avanza un ciclo.
- **Pago vencido.** Hay 7 días de gracia con un banner para quien ve la facturación. Desde el día 8 el taller queda en **solo lectura**: se consulta todo, pero las acciones que modifican se deniegan en el servidor (salvo facturación, ayuda y la cuenta personal). El Dueño ve una vez por sesión la pantalla «Tenés un pago pendiente». Se levanta sola al confirmar el pago.
- **Facturas.** Cada factura se abre como una página imprimible (el navegador la guarda como PDF), solo para quien ve la facturación del propio taller.
- **Ingresos recurrentes (dashboard admin).** El MRR suma el precio mensual equivalente (anual ÷ 12, a precio de lista) de las suscripciones al día de planes de pago, sin pruebas ni cortesías, y se muestra en la línea de resumen del encabezado.
- **Gastos básicos.** Finanzas tiene una vista de gastos junto a la de cobros, solo para quien ve finanzas: categorías, anulación con motivo y resultado del mes (cobrado menos gastos).
- **Sin conexión.** Un aviso en toda pantalla dice que, sin red, lo que se haga no se guarda.
- **Límites del plan Gratis:** 2 usuarios, 20 pedidos al mes y 3 máquinas. Usuarios y máquinas se frenan al agregarlos; los pedidos, al registrar o confirmar uno. Los beneficios del plan que se aplican hoy: reportes y soporte prioritario (los tickets entran con prioridad alta). Inventario y capacidad no se restringen por plan en esta versión.
- **Operario en móvil:** el menú sale de sus permisos y es una vista reducida: Inicio con sus entregas y Producción con sus propias tareas. No ve clientes ni finanzas.
- **IVA:** el taller elige si los precios lo incluyen (por defecto), si se cobra por separado o si no aplica. Con «por separado», el IVA y el redondeo se calculan al registrar el pedido y se congelan con él; el total es lo que debe el cliente. Los reportes de ventas son netos de IVA y el CSV agrega una columna de IVA cuando el periodo lo tiene. Los formatos de fecha y de número de Preferencias se guardan pero todavía no cambian las pantallas.
- **Inventario:** el consumo de insumos se registra a mano (no hay recetas por servicio).
- **Retención de la bitácora:** se conserva 24 meses (configurable con `CROKIS_MESES_DE_BITACORA`, nunca menos de 12). La bitácora sigue siendo de solo inserción; su única salida es `crokis:depurar-bitacora` (el día 1 de cada mes), que declara la depuración en su transacción y solo alcanza registros de más de 12 meses: la base misma rechaza cualquier otro borrado. Cada depuración deja su propia constancia.
- **Producción:** un trabajo nuevo hereda el responsable de otro trabajo del mismo pedido; si no hay, queda sin responsable.
- **Asistente de alta:** lo enciende o apaga la función `onboarding.guiado` (Configuración → Funciones del panel admin); sin esa función registrada va activo.

Pendientes que siguen abiertos (sección 12): la pasarela de pago automática (hoy el pago se confirma a mano), los formatos de fecha y número por taller y restringir por plan las funciones de inventario y capacidad. Los límites del plan Gratis y la vista móvil del Operario quedaron decididos arriba. La matriz de roles internos quedó como la dibuja la pantalla «Usuarios internos»: Super-admin y Soporte.
- **Empresas con varias sucursales (diciembre 2026).** Cada sucursal es un taller aislado y se agrupan con el plan Multitaller (oculto, hasta 5). Quien tiene más de un taller propio ve «Todas las sucursales» (menú de la cuenta): totales del grupo y cifras por sucursal (ventas de los últimos 30 días contra los 30 anteriores, completados, activos, atrasados, por cobrar, capacidad y stock bajo), limitadas a lo que su rol y el plan de cada sucursal permiten. El catálogo se copia desde otra sucursal propia, con vista previa y sin pisar lo existente. No hay clientes ni inventario compartidos. La demostración de una cadena (Visión Digital) se siembra con `php artisan crokis:demo-vision` y se describe en `docs/demo-vision-digital.md`.
