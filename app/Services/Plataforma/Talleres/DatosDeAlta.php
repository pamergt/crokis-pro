<?php

namespace App\Services\Plataforma\Talleres;

use App\Models\Plataforma\Plan;

/**
 * Lo que el equipo de Crokis escribe para dar de alta un taller.
 */
final readonly class DatosDeAlta
{
    /** Departamentos del selector; el primero («Sin definir») no se guarda. */
    public const DEPARTAMENTOS = ['Sin definir', 'Guatemala', 'Quetzaltenango', 'Sacatepéquez', 'Escuintla', 'Alta Verapaz', 'Petén', 'Otro'];

    public function __construct(
        public string $nombre,
        public ?string $departamento,
        public ?string $zona,
        public Plan $plan,
        public string $ciclo,
        public string $dueno,
        public string $correo,
    ) {}
}
