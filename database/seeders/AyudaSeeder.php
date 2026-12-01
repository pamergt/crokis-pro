<?php

namespace Database\Seeders;

use App\Models\Soporte\PreguntaFrecuente;
use App\Models\Soporte\TemaAyuda;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * El contenido del centro de ayuda: los siete temas y las veintiuna preguntas
 * frecuentes del diseño. Es parte del producto, no demostración: corre en todos
 * los entornos, producción incluida.
 *
 * Es idempotente: los temas y las preguntas se buscan por su clave, así que
 * volver a correrla actualiza el texto sin duplicar. La ayuda es global (no es
 * de un taller) y las tablas no tienen aislamiento por fila.
 */
class AyudaSeeder extends Seeder
{
    /**
     * Cada tema: clave y nombre. El orden de la lista es el orden en pantalla.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const TEMAS = [
        ['empezar', 'Primeros pasos'],
        ['pedidos', 'Pedidos y entregas'],
        ['catalogo', 'Catálogo y precios'],
        ['produccion', 'Producción y capacidad'],
        ['inventario', 'Inventario'],
        ['dinero', 'Cobros'],
        ['cuenta', 'Cuenta y equipo'],
    ];

    /**
     * Cada pregunta: tema, clave, pregunta, respuesta, pasos numerados y, si
     * lleva a un módulo del workspace, el módulo y el texto del enlace. El orden
     * dentro de cada tema es el de la lista.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: list<string>, 5: string|null, 6: string|null}>
     */
    private const PREGUNTAS = [
        [
            'empezar', 'por-donde-empiezo',
            '¿Por dónde empiezo si acabo de entrar?',
            'Primero cargá tus máquinas y tus servicios. Con eso Crokis ya sabe qué técnicas ofrecés, cuánto te cabe por semana y a qué precio cotizar. Los pedidos que registrés después se acomodan solos en la agenda.',
            [
                'Registrá tus máquinas con su rendimiento aproximado.',
                'Armá tu catálogo con las escalas de precio por cantidad.',
                'Cargá tu primer pedido y asignale día y máquina.',
            ],
            'maquinas', 'Ir a Máquinas y capacidad',
        ],
        [
            'empezar', 'sin-llenar-todo-de-una-vez',
            '¿Puedo usar el sistema sin llenar todo de una vez?',
            'Sí. Lo mínimo para trabajar es una máquina y un servicio. Lo demás (inventario, clientes, plantillas de mensajes) lo podés ir llenando conforme lo necesités; nada se bloquea por estar vacío.',
            [],
            null, null,
        ],
        [
            'pedidos', 'registrar-un-pedido-nuevo',
            '¿Cómo registro un pedido nuevo?',
            'Desde Pedidos, con el botón "Nuevo pedido". Elegís cliente y servicio, y las características que te pide cambian según la categoría: tallas y colores para prendas, medidas para rígidos. El precio sale de tus escalas y podés ajustarlo para ese cliente.',
            [
                'Elegí el cliente, o creálo ahí mismo.',
                'Elegí el servicio y la cantidad; el precio se calcula solo.',
                'Si le das otro precio a ese cliente, activá el ajuste de precio.',
                'Ponele fecha de entrega y forma de entrega.',
            ],
            'pedidos', 'Ir a Pedidos',
        ],
        [
            'pedidos', 'entregado-o-listo-para-entregar',
            '¿Qué diferencia hay entre "Entregado" y "Listo para entregar"?',
            'Depende de cómo sale el pedido. Si el cliente lo recoge en el taller, al terminar producción queda "Entregado" y ahí se cierra. Si va a domicilio, queda "Listo para entregar" y pasa a la pestaña Entregas, donde le seguís la pista fase por fase hasta que llega.',
            [],
            null, null,
        ],
        [
            'pedidos', 'rastreo-con-el-transportista',
            '¿Crokis rastrea el paquete con el transportista?',
            'No. El rastreo lo llevás vos: guardás el número de guía y movés la tarjeta a la fase en que va el paquete. Lo que sí hace Crokis es armar el mensaje de WhatsApp con la guía para que el cliente rastree por su cuenta.',
            [],
            null, null,
        ],
        [
            'pedidos', 'cambiar-la-fecha-de-entrega',
            '¿Cómo cambio la fecha de entrega de un pedido?',
            'Abrís el pedido y editás la fecha. Si eso deja el día saturado, Producción te lo marca en rojo y te sugiere mover algo, pero no te lo impide: vos decidís si el taller aguanta.',
            [],
            null, null,
        ],
        [
            'catalogo', 'precios-por-cantidad',
            '¿Cómo pongo precios por cantidad?',
            'Cada servicio tiene una tabla de escalas: desde, hasta y precio unitario. Dejá la última escala sin tope para que cualquier cantidad grande caiga ahí. Al cotizar, Crokis busca la escala que corresponde a la cantidad y usa ese precio.',
            [
                'Abrí el servicio en Catálogo.',
                'Llená desde, hasta y precio unitario de cada escala.',
                'Dejá la última sin tope y probá una cantidad en la vista previa.',
            ],
            'catalogo', 'Ir a Catálogo',
        ],
        [
            'catalogo', 'cobrarle-distinto-a-un-cliente',
            '¿Puedo cobrarle distinto a un cliente sin cambiar mi precio de lista?',
            'Sí. Al armar el pedido activá el ajuste de precio para esa línea y ponés el valor especial, más alto o más bajo. Tu escala queda intacta y el ajuste solo aplica a ese pedido.',
            [],
            null, null,
        ],
        [
            'catalogo', 'cambiar-un-precio-y-cotizaciones',
            'Si cambio un precio, ¿se afectan las cotizaciones que ya mandé?',
            'No. El precio nuevo aplica de ahí en adelante. Lo que ya enviaste conserva el precio con el que salió, para que no te desmienta un cliente con una cotización en la mano.',
            [],
            null, null,
        ],
        [
            'catalogo', 'categoria-que-no-esta-en-la-lista',
            '¿Qué hago si mi categoría de producto no está en la lista?',
            'Al final del desplegable hay una opción para crear la categoría. La creás ahí mismo, con las características que le correspondan, y queda seleccionada de una vez.',
            [],
            null, null,
        ],
        [
            'produccion', 'reprogramar-un-trabajo',
            '¿Cómo reprogramo un trabajo de un día a otro?',
            'En Producción, arrastrás la tarjeta al día o a la máquina que querés. La carga de los dos días se recalcula al instante y, si uno queda por encima de su capacidad, se marca como saturado.',
            [],
            'produccion', 'Ir a Producción',
        ],
        [
            'produccion', 'capacidad-declarada-y-real',
            '¿Qué significa capacidad declarada y capacidad real?',
            'La declarada es lo que vos decís que te cabe por semana. La real es lo que de verdad salió del taller en las últimas cuatro semanas. Cuando la real queda por debajo, Crokis programa con ese número para no prometer entregas que no dan.',
            [],
            null, null,
        ],
        [
            'produccion', 'maquina-en-mantenimiento',
            'Una máquina está en mantenimiento. ¿Qué hago?',
            'Cambiala a "En mantenimiento" en Máquinas. Se queda guardada con sus specs, pero sale de la agenda y su capacidad deja de contar mientras esté parada.',
            [],
            null, null,
        ],
        [
            'inventario', 'punto-de-reorden',
            '¿Cómo funciona el punto de reorden?',
            'Es la cantidad mínima que querés tener en bodega. Cuando el stock la alcanza, el insumo pasa a "Bajo" y aparece en las alertas de arriba, para que compres antes de quedarte parado a medio pedido.',
            [],
            'inventario', 'Ir a Inventario',
        ],
        [
            'inventario', 'inventario-se-descuenta-solo',
            '¿El inventario se descuenta solo al producir?',
            'Por ahora no. Registrás las entradas y salidas a mano desde el botón de movimiento. Así el sistema no adivina consumos que no ocurrieron.',
            [],
            null, null,
        ],
        [
            'dinero', 'registrar-un-anticipo',
            '¿Cómo registro un anticipo del 50%?',
            'En Finanzas, abrís el pedido y registrás el abono. El saldo pendiente se recalcula solo y el estado pasa a "Anticipo pagado". Cuando entre el resto, registrás el segundo abono y queda "Pagado".',
            [
                'Buscá el pedido en la tabla de pagos.',
                'Registrá el abono con fecha, forma de pago y referencia.',
                'Verificá que el saldo pendiente quedó como esperabas.',
            ],
            'finanzas', 'Ir a Finanzas',
        ],
        [
            'dinero', 'factura-de-la-suscripcion',
            '¿Esto es lo mismo que la factura de mi suscripción?',
            'No. Finanzas es el dinero de tus pedidos: lo que te pagan tus clientes. Lo que vos pagás por usar Crokis Pro está en Configuración, en Plan y facturación.',
            [],
            null, null,
        ],
        [
            'dinero', 'cuanto-me-deben',
            '¿Puedo ver cuánto me deben en total?',
            'Sí, en la tarjeta "Por cobrar" de Finanzas. Suma los saldos pendientes de todos los pedidos, y la tabla te deja filtrar solo los que tienen saldo.',
            [],
            null, null,
        ],
        [
            'cuenta', 'invitar-a-alguien-del-equipo',
            '¿Cómo invito a alguien de mi equipo?',
            'En Configuración, en Usuarios y roles, con el botón "Invitar usuario". Le mandás el correo y elegís su rol; le llega un enlace para definir su contraseña.',
            [
                'Entrá a Configuración › Usuarios y roles.',
                'Invitá con el correo y elegí el rol.',
                'La invitación queda pendiente hasta que la persona active su cuenta.',
            ],
            'config', 'Ir a Configuración',
        ],
        [
            'cuenta', 'que-puede-ver-cada-rol',
            '¿Qué puede ver cada rol?',
            'Dueño o admin ve todo. Gerente de producción maneja pedidos, producción, clientes e inventario, sin facturación ni usuarios. Ventas crea pedidos y cotizaciones y atiende clientes. Operario solo ve los trabajos que tiene asignados y actualiza su estado.',
            [],
            null, null,
        ],
        [
            'cuenta', 'cambiar-mi-contrasena',
            '¿Cómo cambio mi contraseña?',
            'En Mi cuenta, en Seguridad. Te pide la contraseña actual y la nueva dos veces; el medidor te dice si cumple los requisitos antes de guardar.',
            [],
            'cuenta', 'Ir a Mi cuenta',
        ],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $temas = [];

            foreach (self::TEMAS as $orden => [$clave, $nombre]) {
                $temas[$clave] = TemaAyuda::query()->updateOrCreate(
                    ['clave' => $clave],
                    ['nombre' => $nombre, 'orden' => $orden],
                );
            }

            $ordenPorTema = [];

            foreach (self::PREGUNTAS as [$tema, $clave, $pregunta, $respuesta, $pasos, $modulo, $etiqueta]) {
                $ordenPorTema[$tema] = ($ordenPorTema[$tema] ?? 0) + 1;

                PreguntaFrecuente::query()->updateOrCreate(
                    ['clave' => $clave],
                    [
                        'tema_id' => $temas[$tema]->getKey(),
                        'pregunta' => $pregunta,
                        'respuesta' => $respuesta,
                        'pasos' => $pasos,
                        'enlace_modulo' => $modulo,
                        'enlace_etiqueta' => $etiqueta,
                        'orden' => $ordenPorTema[$tema],
                        'activa' => true,
                    ],
                );
            }
        });
    }
}
