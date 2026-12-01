<?php

namespace App\Enums;

enum TonoNotificacion: string
{
    case Info = 'info';
    case Exito = 'exito';
    case Aviso = 'aviso';
    case Alerta = 'alerta';
}
