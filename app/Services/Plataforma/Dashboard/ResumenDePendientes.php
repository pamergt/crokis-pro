<?php

namespace App\Services\Plataforma\Dashboard;

/**
 * Los talleres con invitación pendiente: cuántos son, cuántos llevan mucho
 * esperando y los que más llevan.
 */
final readonly class ResumenDePendientes
{
    /**
     * @param  list<PendienteDeActivacion>  $lista  los que más llevan esperando, primero
     */
    public function __construct(
        public int $total,
        public int $conEsperaLarga,
        public array $lista,
    ) {}
}
