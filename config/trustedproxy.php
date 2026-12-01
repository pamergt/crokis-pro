<?php

/*
|--------------------------------------------------------------------------
| Proxies de confianza
|--------------------------------------------------------------------------
|
| Detrás de un balanceador o proxy inverso, la IP real del visitante llega
| en cabeceras X-Forwarded-*. Sin declarar el proxy, toda petición parece
| venir de él: los límites por IP se comparten entre todos y las IP de la
| bitácora no sirven.
|
| TRUSTED_PROXIES: IP o rangos CIDR separados por coma, o `*` si la
| aplicación solo es alcanzable a través del proxy. Vacío = ninguno.
|
*/

$proxies = env('TRUSTED_PROXIES');

return [

    'proxies' => match (true) {
        $proxies === null, $proxies === '' => null,
        $proxies === '*' => '*',
        default => array_map('trim', explode(',', $proxies)),
    },

];
