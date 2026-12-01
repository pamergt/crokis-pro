<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Un taller cuyo dueño todavía no activó su cuenta.
 */
final readonly class PendienteDeActivacion
{
    public function __construct(
        public string $uuid,
        public string $nombre,
        public string $iniciales,
        /** Correo al que se mandó la invitación; vacío si no se conoce. */
        public string $correo,
        /** Días de calendario desde el último envío de la invitación. */
        public int $dias,
        /** Verdadero si la invitación lleva tanto tiempo que ya venció. */
        public bool $esperaLarga,
    ) {}
}
