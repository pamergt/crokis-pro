<?php

/*
|--------------------------------------------------------------------------
| Configuración propia de Crokis Pro
|--------------------------------------------------------------------------
|
| Parámetros de seguridad y de negocio que no pertenecen al framework.
| Todo valor sensible al entorno se lee de variables de entorno.
|
*/

return [

    'acceso' => [

        // Bloqueo por intentos fallidos de contraseña (por correo).
        'intentos_maximos' => (int) env('CROKIS_INTENTOS_MAXIMOS', 5),
        'minutos_bloqueo' => (int) env('CROKIS_MINUTOS_BLOQUEO', 15),

        // Límite por IP para frenar el rociado de contraseñas.
        'intentos_por_ip_por_minuto' => (int) env('CROKIS_INTENTOS_POR_IP', 30),

        // Código de verificación en dos pasos (se envía al correo).
        'codigo' => [
            'digitos' => 6,
            'minutos_vigencia' => 5,
            'intentos_maximos' => 5,
            'segundos_entre_envios' => 60,
            'envios_por_hora' => (int) env('CROKIS_CODIGOS_POR_HORA', 6),
        ],

        // Inicio de sesión a medias (contraseña correcta, falta el código).
        'minutos_ingreso_pendiente' => 15,

        // Dispositivo de confianza: no vuelve a pedir código durante este plazo.
        'dispositivo' => [
            'cookie' => 'crokis_dispositivo',
            'dias_confianza' => (int) env('CROKIS_DIAS_DISPOSITIVO', 30),
            // El equipo interno entra a los datos de todos los talleres: su dispositivo de confianza dura menos.
            'dias_confianza_interno' => (int) env('CROKIS_DIAS_DISPOSITIVO_INTERNO', 7),
        ],

        // Token de sesión: la cookie guarda el token, la base solo su hash.
        'sesion' => [
            'cookie' => 'crokis_sesion',
            'minutos_inactividad' => (int) env('CROKIS_MINUTOS_INACTIVIDAD', 120),
            'horas_maximas' => (int) env('CROKIS_HORAS_SESION', 12),
            'dias_recordada' => (int) env('CROKIS_DIAS_SESION_RECORDADA', 30),
            'segundos_entre_registros_de_uso' => 60,
        ],

        // Cambio de correo: enlace de confirmación al buzón nuevo.
        'cambio_correo' => [
            'minutos_vigencia' => 120,
        ],

        'invitacion' => [
            'dias_vigencia' => (int) env('CROKIS_DIAS_INVITACION', 7),
            'segundos_entre_reenvios' => 60,
            // Invitaciones nuevas que puede mandar un mismo taller por hora.
            'por_taller_por_hora' => (int) env('CROKIS_INVITACIONES_POR_HORA', 30),
        ],

        // Dominio que deben tener los correos del equipo interno. Vacío = cualquiera.
        'dominio_interno' => env('CROKIS_DOMINIO_INTERNO', 'crokis.com'),
    ],

    // Topes de uso razonable por taller: protegen el almacenamiento y la base de un abuso o un descuido.
    'topes' => [
        // Pedidos guardados como borrador que un taller puede tener a la vez.
        'borradores_por_taller' => (int) env('CROKIS_BORRADORES_POR_TALLER', 30),
        // Arte de los pedidos (archivos de diseño) que un taller puede guardar en total.
        'arte_por_taller_mb' => (int) env('CROKIS_ARTE_POR_TALLER_MB', 2048),
    ],

    // La bitácora es de solo inserción; lo que pasa de este plazo lo depura `crokis:depurar-bitacora`
    // (nunca menos de 12 meses: la base misma lo impide).
    'auditoria' => [
        'meses_de_retencion' => (int) env('CROKIS_MESES_DE_BITACORA', 24),
    ],

    'soporte' => [
        'correo' => env('CROKIS_CORREO_SOPORTE', 'hola@crokis.com'),
    ],

];
