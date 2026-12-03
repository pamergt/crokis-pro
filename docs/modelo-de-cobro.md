# Modelo de cobro para empresas con varias sucursales

> **Estado: propuesta, pendiente de decisión.** Nada de esto está construido ni cambia los precios que hoy ve el sistema. Sirve para decidir con números y para responder a Visión Digital cuando pregunte «¿cuánto cuesta?».

## 1. Cómo cobra el sistema hoy

- Cada sucursal es un **taller** y tiene **su propia suscripción**, con su propia factura y su propio ciclo.
- Los planes son: Gratis (2 usuarios, 20 pedidos al mes, 3 máquinas), **Taller** a Q 349 al mes y **Multitaller** a Q 599 al mes (oculto, «hasta 5 talleres»).
- El «hasta 5 talleres» del plan Multitaller **no está implementado**: ningún código revisa el límite (solo se muestra en el panel) y no existe una suscripción del grupo. Si cada sucursal toma el plan Multitaller, **cada una paga Q 599**. Es decir, hoy ese plan sería más caro que el plan Taller y no cumple lo que promete.
- No hay factura consolidada del grupo.

## 2. Las opciones

| Modelo | A favor | En contra | ¿Encaja? |
|---|---|---|---|
| **Por usuario** | Es lo que la gente espera del software. | Los que más usan el sistema son los operarios (avanzan tareas todo el día) y son de bajo sueldo: si cada uno cuesta, el negocio deja fuera a los que generan los datos. Un taller con 8 usuarios paga más que uno con 2 sin recibir más valor. | No |
| **Por pedidos al mes** | Justo para quien empieza. | Castiga el crecimiento, la factura varía cada mes y el cliente teme pasarse. | Solo como límite del plan Gratis |
| **Por máquina** | Va con la capacidad. | Hay que contar y auditar máquinas; complica la venta. | No |
| **Por sucursal (taller)** | Cada sucursal es una unidad real: su propio equipo, máquinas, inventario y caja. Es fácil de explicar («pagás por cada local»), crece con el cliente y es lo que el sistema ya hace. | Para una cadena grande el precio se siente alto si no hay descuento por volumen. | **Sí** |
| **Precio fijo del grupo** (como el Multitaller de hoy) | Simple. | Q 599 por 5 sucursales son **Q 120 cada una**, un 66 % menos que el plan Taller, justo para quien más valor recibe. Y a la sexta sucursal hay un salto. | No tal cual |

## 3. Recomendación

**Cobrar por sucursal, con usuarios, pedidos y máquinas ilimitados, y precio decreciente por cada sucursal adicional.** Precios mensuales, más IVA, en quetzales:

| Sucursal | Precio mensual | Contra la primera |
|---|---|---|
| 1.ª | Q 349 (el plan Taller de hoy) | — |
| 2.ª a 5.ª | **Q 249** cada una | −29 % |
| 6.ª a 10.ª | **Q 199** cada una | −43 % |
| 11.ª en adelante | **Q 149** cada una (y se conversa) | −57 % |

Pago anual: dos meses gratis, como hoy (Q 3,490 la primera).

**Lo que pagaría cada empresa**

| Sucursales | Cuenta | Mensual | Por sucursal |
|---|---|---|---|
| 1 | 349 | Q 349 | Q 349 |
| 2 | 349 + 249 | Q 598 | Q 299 |
| **4 (Visión Digital)** | 349 + 3 × 249 | **Q 1,096** | Q 274 |
| 5 | 349 + 4 × 249 | Q 1,345 | Q 269 |
| 8 | 349 + 4 × 249 + 3 × 199 | Q 1,942 | Q 243 |
| 12 | 349 + 4 × 249 + 5 × 199 + 2 × 149 | Q 2,638 | Q 220 |
| 20+ | Contrato | A medida | — |

**Más de 5 sucursales** (la pregunta abierta): no hay tope. La escala sigue bajando hasta Q 149 y a partir de unas 20 sucursales se firma un contrato con soporte dedicado. Así nunca hay un salto raro al crecer.

**Extras que valen la pena cobrar aparte** (todos opcionales):
- **Puesta en marcha**: Q 2,500 a Q 5,000 una sola vez por empresa (carga de catálogo y clientes, capacitación del equipo en cada sucursal).
- **Soporte prioritario** ya viene en el plan de pago; un soporte con respuesta garantizada puede ser un extra para cadenas.

## 4. Una variante a considerar: «punto de venta»

Visión Digital tiene tres tiendas que atienden mostrador y una planta que produce. Si en esas tiendas la producción es mínima, tiene sentido un tipo de sucursal **«punto de venta»** (pedidos, clientes y cobros; sin máquinas ni producción propia) a **Q 149**, y la sucursal con producción al precio completo. Con eso, una cadena de 3 tiendas y 1 planta pagaría 3 × 149 + 349 = **Q 796**. **No lo recomiendo todavía**: primero hay que confirmar con la empresa cómo operan sus tiendas, y para que valga la pena el sistema tendría que permitir **derivar un pedido de la tienda a la planta** (hoy no existe, ver `docs/demo-vision-digital.md`, sección «Lo que todavía no hace una cadena»).

## 5. Qué hace falta para que el sistema cobre así

| Hoy | Hace falta |
|---|---|
| Se puede operar **sin desarrollar nada**: crear en Planes dos o tres planes ocultos («Sucursal adicional 2–5», «6–10», «11+») y asignar a cada sucursal el que le toca. | Una persona del equipo que lo mantenga a mano. Cada sucursal recibe su propia factura. |
| El límite «hasta N talleres» no se hace cumplir. | Decidir si hace falta (con precio por sucursal ya no es necesario). |
| No hay factura ni cobro del grupo. | Una **cuenta de empresa** que agrupe las sucursales: un titular, un método de pago y **una factura consolidada** con una línea por sucursal. Es el desarrollo más importante de esta propuesta. |
| No hay descuento automático por escalón. | Calcularlo al agregar o quitar una sucursal (prorrateo del primer mes). |
| La factura electrónica (FEL) no está integrada. | Ver `docs/pendientes.md`, sección 1. |

## 6. Cómo validarlo antes de fijarlo

1. Preguntar a Visión Digital y a otras 3 o 4 empresas con varios locales cuánto pagan hoy por software de gestión (o por hojas de cálculo y horas de administración) y cuánto les parece razonable por sucursal.
2. Probar el precio de la primera sucursal (Q 349) con talleres pequeños: es el que más se compara con alternativas.
3. Revisar a los 3 meses con la factura real de las primeras cadenas: cuántas sucursales activan y cuántos usuarios por sucursal.

Las cifras de este documento son una propuesta de producto, no un estudio de mercado: ajustalas con lo que respondan los primeros clientes.
