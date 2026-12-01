<?php

/*
|--------------------------------------------------------------------------
| Avisos que una persona puede encender o apagar desde «Mi cuenta»
|--------------------------------------------------------------------------
|
| `en_app` y `por_correo` son los valores por defecto cuando la persona
| todavía no guardó su preferencia (comunicacion.preferencias_notificacion).
|
*/

return [

    'catalogo' => [
        'pedido_atrasado' => [
            'etiqueta' => 'Pedido atrasado',
            'ayuda' => 'Cuando una entrega pasa de su fecha.',
            'en_app' => true,
            'por_correo' => true,
        ],
        'entrega_proxima' => [
            'etiqueta' => 'Entrega próxima',
            'ayuda' => 'Dos días antes de la fecha de entrega.',
            'en_app' => true,
            'por_correo' => false,
        ],
        'stock_bajo' => [
            'etiqueta' => 'Stock bajo',
            'ayuda' => 'Cuando un insumo llega a su punto de reorden.',
            'en_app' => true,
            'por_correo' => false,
        ],
        'mockup_aprobado' => [
            'etiqueta' => 'Mockup aprobado',
            'ayuda' => 'Cuando un cliente aprueba el arte.',
            'en_app' => true,
            'por_correo' => false,
        ],
        'invitacion_aceptada' => [
            'etiqueta' => 'Invitación aceptada',
            'ayuda' => 'Cuando alguien que invitaste activa su cuenta.',
            'en_app' => true,
            'por_correo' => false,
        ],
        'respuesta_soporte' => [
            'etiqueta' => 'Respuesta de soporte',
            'ayuda' => 'Cuando el equipo de Crokis contesta tu consulta.',
            'en_app' => true,
            'por_correo' => true,
        ],
    ],

];
