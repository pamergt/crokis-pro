<?php

/*
|--------------------------------------------------------------------------
| Avisos que una persona puede encender o apagar desde «Mi cuenta»
|--------------------------------------------------------------------------
|
| La lista, los textos y el orden son los de la pantalla «Qué te avisamos y
| por dónde». `en_app` y `por_correo` son los valores por defecto cuando la
| persona todavía no guardó su preferencia
| (comunicacion.preferencias_notificacion). `importante` marca los que deja
| encendidos el botón «Solo lo importante».
|
| Un aviso que no está en esta lista (por ejemplo `invitacion_aceptada`) no
| se puede apagar: App\Services\Comunicacion\Notificador lo entrega siempre
| en la app.
|
*/

return [

    'catalogo' => [
        'nuevo_pedido' => [
            'etiqueta' => 'Nuevo pedido',
            'ayuda' => 'Cuando alguien del equipo registra un pedido',
            'en_app' => true,
            'por_correo' => true,
            'importante' => false,
        ],
        'mockup_aprobado' => [
            'etiqueta' => 'Mockup aprobado',
            'ayuda' => 'Cuando el cliente aprueba el arte y puede entrar a producción',
            'en_app' => true,
            'por_correo' => true,
            'importante' => false,
        ],
        'mensaje_de_cliente' => [
            'etiqueta' => 'Mensaje de cliente',
            'ayuda' => 'Respuestas y consultas sobre sus pedidos',
            'en_app' => true,
            'por_correo' => false,
            'importante' => false,
        ],
        'pedido_proximo_a_vencer' => [
            'etiqueta' => 'Pedido próximo a vencer',
            'ayuda' => 'Dos días antes de la fecha de entrega',
            'en_app' => true,
            'por_correo' => true,
            'importante' => true,
        ],
        'pedido_atrasado' => [
            'etiqueta' => 'Pedido atrasado',
            'ayuda' => 'Cuando un pedido pasa su fecha de entrega sin entregarse, y un recordatorio cada 3 días',
            'en_app' => true,
            'por_correo' => true,
            'importante' => true,
        ],
        'stock_bajo' => [
            'etiqueta' => 'Stock bajo',
            'ayuda' => 'Cuando un insumo llega a su punto de reorden',
            'en_app' => true,
            'por_correo' => false,
            'importante' => true,
        ],
    ],

];
