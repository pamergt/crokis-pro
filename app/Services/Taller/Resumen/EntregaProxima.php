<?php

namespace App\Services\Taller\Resumen;

use App\Enums\SituacionEntrega;
use Carbon\CarbonImmutable;

/**
 * Una fila de «Próximos a entregar».
 */
final readonly class EntregaProxima
{
    /**
     * @param  CarbonImmutable  $entrega  Fecha de entrega, con su hora si el pedido la tiene.
     * @param  int  $dias  Días que faltan desde hoy; negativo si la fecha ya pasó.
     */
    public function __construct(
        public string $cliente,
        public string $iniciales,
        public string $producto,
        public CarbonImmutable $entrega,
        public bool $tieneHora,
        public int $dias,
        public bool $atrasada,
        public SituacionEntrega $situacion,
    ) {}

    /**
     * «Hoy, 4:00 PM», «Mañana», «Jueves 10» o «Venció el 8 sep».
     */
    public function cuando(): string
    {
        return match (true) {
            $this->dias < 0 => 'Venció el '.rtrim($this->entrega->translatedFormat('j M'), '.'),
            $this->dias === 0 => 'Hoy'.($this->tieneHora ? ', '.$this->entrega->format('g:i A') : ''),
            $this->dias === 1 => 'Mañana',
            default => ucfirst($this->entrega->translatedFormat('l j')),
        };
    }
}
