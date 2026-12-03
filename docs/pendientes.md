# Pendientes que necesitan una decisión, un dato o una cuenta

Todo lo que se pudo decidir con criterio de producto ya está decidido y construido (ver `docs/contexto-del-producto.md`, sección 14). Lo que sigue **no se puede definir desde el código**: depende de contratos, cuentas, leyes o del negocio. Para cada punto está lo que se recomienda, para que decidir sea rápido.

## 1. Cobro y facturación (lo que más urge)

| Qué | Por qué no se puede cerrar | Recomendación | Qué se necesita |
|---|---|---|---|
| **Pasarela de pago** | Exige contrato y llaves de un proveedor. Hoy el pago es manual: el taller solicita, Crokis confirma. | Evaluar proveedores con cobro recurrente en quetzales y buena presencia en Guatemala (por ejemplo Recurrente; también Pagadito o el botón de pago de un banco como BAC). Verificá disponibilidad y comisiones antes de elegir: Stripe, hasta donde sé, no abre cuentas a empresas guatemaltecas. | Proveedor elegido, cuenta comercial, llaves de prueba y producción, secreto de los avisos (webhook). La integración llama a `GestorDeSuscripciones::marcarPagada` y `ConfirmacionDeSolicitudes`. |
| **Factura electrónica (FEL) de la SAT** | Es una obligación legal que exige un certificador autorizado. El sistema genera un **comprobante de cobro**, y lo dice en su leyenda, para no hacerlo pasar por factura. | Contratar un certificador FEL (por ejemplo Infile, Digifact o Megaprint) y emitir una factura por cada pago confirmado. | Certificador y sus credenciales, régimen tributario de Crokis, y la decisión de si el comprobante pasa a ser la factura. |
| **Datos fiscales de Crokis** | Son datos de la empresa. | Cargarlos desde **Configuración → General → Facturación y cobros**. | Razón social, NIT y dirección fiscal. |
| **Instrucciones de pago** | Son los datos bancarios reales. | Cargarlas en el mismo grupo: se muestran al taller en la solicitud de plan, en el cobro pendiente, en el aviso de mora y en el correo del cobro. | Banco, cuenta, nombre del titular y cómo avisar el pago. |
| **IVA de los planes** | La pantalla de Plan dice «Q 349 por mes, más IVA» y el comprobante suma el 12 % encima. | Confirmar que el precio de lista es sin IVA, o cambiar la leyenda y el cálculo si ya lo incluye. | Confirmar el régimen de Crokis y si el precio incluye IVA. |
| **Precios y límites de los planes** | Es estrategia comercial. | Los precios son los del diseño (Q 349 y Q 599). El plan Gratis quedó en 2 usuarios, 20 pedidos al mes y 3 máquinas; se editan en Planes. | Confirmar o ajustar. |
| **Política de mora y cancelación** | Es una regla del negocio. | Quedó: 7 días de gracia, desde el día 8 solo lectura, sin cancelación automática ni prorrateo ni devoluciones. | Confirmar, o definir cuántos días de mora llevan a cancelar, y la política de devoluciones. |

## 2. Cuentas e infraestructura (sin ellas no se puede publicar)

| Qué | Recomendación | Qué se necesita |
|---|---|---|
| **Dominio y HTTPS** | Un dominio propio con certificado automático. | Dominio y acceso al DNS. |
| **Hosting y base de datos** | Servidor virtual con Laravel Forge o equivalente, más PostgreSQL administrado. Guía en `docs/despliegue.md`. | Proveedor, presupuesto y región. |
| **Correo transaccional** | Postmark, Amazon SES, Resend o Mailgun por SMTP. Sin él no llegan códigos ni invitaciones. | Proveedor, y en el DNS SPF, DKIM y DMARC. |
| **Direcciones de correo** | `hola@`, `soporte@`, `no-responder@` del dominio. | Crearlas y confirmar cuáles son. |
| **Respaldos** | Base de datos diaria con copia externa, y copia del arte de los pedidos. | Dónde guardarlos y quién prueba restaurar. |
| **Monitoreo de errores** | Sentry u otro, más una alerta si el cron deja de correr. | Cuenta y llave. |
| **Primer administrador** | `php artisan crokis:crear-administrador`. | Quién es y su correo. |

## 3. Legal y cumplimiento

| Qué | Estado | Qué se necesita |
|---|---|---|
| **Términos de uso y privacidad** | Los textos son los del diseño, no revisados. | Que los revise un abogado. |
| **Tratamiento de datos de los clientes de los talleres** | El sistema los guarda y aísla por taller, pero la política (qué se conserva y por cuánto tras cancelar) no está escrita. | Definir plazo y si el taller puede exportar o borrar sus datos. |
| **Retención de la bitácora** | 24 meses, configurable, nunca menos de 12. | Confirmar el plazo con el área legal. |
| **Prueba de seguridad externa** | Hubo dos revisiones internas independientes, sin hallazgos graves abiertos. | Valorar una prueba de penetración antes de abrir al público. |

## 4. Producto (fuera de esta versión, a decidir si se hace)

| Qué | Nota |
|---|---|
| **Plan Multitaller / empresas con varias sucursales** | Hoy hay un plan oculto (hasta 5 talleres, Q 599 al mes) **que no se hace cumplir**: cada sucursal tiene su propia suscripción y paga el precio completo del plan. Hay pantalla «Todas las sucursales» y copia de catálogo entre sucursales propias. Siguen sin definirse: clientes compartidos, traslados de inventario, **derivar pedidos de una sucursal a otra**, reportes consolidados con exportación, catálogo central con precios por sucursal y la facturación única del grupo. Propuesta de cobro en `docs/modelo-de-cobro.md`. |
| **Portal del cliente del taller** | Hoy los clientes no inician sesión: el taller registra por ellos la aprobación del mockup. Sería otro producto. |
| **WhatsApp automático** | Hoy se abre un enlace con el mensaje listo; una integración real necesita una cuenta de WhatsApp Business y un proveedor. |
| **Integración con transportistas** | Hoy las fases del envío se mueven a mano. Cada transportista exige contrato y credenciales. |
| **Mapa del perfil del taller** | Necesita un proveedor de mapas y su llave. |
| **Cotizaciones en PDF** | Existe la función en el panel, pero no hay nada construido detrás. |
| **Formatos de fecha y de número en toda la interfaz** | La preferencia solo rige en los mensajes que arma el sistema (por ejemplo `{fecha}` y `{saldo}`). Cambiarla en las pantallas toca casi todo. |
| **Restringir inventario y capacidad por plan** | Hoy solo se limita por números (usuarios, pedidos, máquinas), reportes y soporte prioritario. |
| **Consumo de inventario por pedido** | Hoy es manual; automatizarlo exige definir cuánto insumo gasta cada servicio. |
| **Roles internos de finanzas y ventas** | Existen Super-admin y Soporte, como en la pantalla de usuarios internos. |
| **Importación masiva** (clientes, catálogo) | Si los talleres llegan con datos en hojas de cálculo, conviene una importación. |

## 5. Para el arranque

- Contenido real de **Ayuda** (guías y preguntas frecuentes): hoy es el del diseño.
- Textos finales de las **plantillas de correo** (Configuración → Correos).
- Un **taller piloto** para probar de punta a punta antes de abrir.
- Invitar al **equipo interno real** de Crokis (Super-admin y Soporte).

## 6. Visión Digital (demostración)

Se preparó una demostración para presentar el producto a Visión Digital (guía en `docs/demo-vision-digital.md`). Con lo que se encontró en su sitio público (`visiondigital.com.gt`) se armó la demo; lo demás es un supuesto a confirmar:

| Qué | Estado | Qué se necesita |
|---|---|---|
| **Perfil de la empresa** | Litografía, imprenta digital y librería, con **tres tiendas** (Cayalá, Las Majadas y Vista Hermosa) y una **planta litográfica** (zona 12). Nombres, direcciones y teléfono son los públicos. | Confirmar con la empresa qué sucursales siguen vigentes, qué produce cada tienda y sus horarios (los de la demo son supuestos). |
| **Equipos, personas, clientes y precios** | Inventados (salvo tres precios públicos: tarjetas, stickers y photobook). | Un ejemplo real de catálogo, equipos y flujo de trabajo, si se quiere mostrar con sus datos. |
| **Marca** | Logo y magenta `#E3007E` de la empresa en la demo. El logo no está en el repositorio (es público): se coloca en `storage/app/private/demo/visiondigital-logo.png`. | Autorización de la empresa para mostrar su marca en la presentación. |
| **Tiendas que envían trabajo a la planta** | **No existe**: un pedido se produce en la sucursal que lo recibe. Es lo primero que una empresa así va a pedir. | Decidir si se construye «derivar pedido a otra sucursal» (con seguimiento de vuelta) y cómo se cobra. |
| **Librería y tienda en línea** | Lo que Crokis hace es producción por pedido; la venta de útiles al detalle (punto de venta) y su tienda en línea quedan fuera. | Confirmar si el alcance es solo la imprenta. |
| **Modelo de cobro** | Pendiente de decisión. Propuesta por sucursal con descuento por escalón: `docs/modelo-de-cobro.md`. | Decidir el modelo y construir la cuenta de empresa con factura consolidada. |
