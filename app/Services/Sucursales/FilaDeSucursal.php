<?php

namespace App\Services\Sucursales;

use App\Services\Reportes\Indicador;

/**
 * Una sucursal de la pantalla: quién es, el rol de la persona ahí y, si se
 * pudo leer, sus cifras. `cifras` es nulo cuando está pausada o falló la lectura.
 */
final readonly class FilaDeSucursal
{
    public function __construct(
        public string $uuid,
        public string $nombre,
        public ?string $zona,
        public string $iniciales,
        public string $rol,
        public bool $actual,
        public EstadoDeSucursal $estado,
        public ?CifrasDeSucursal $cifras = null,
    ) {}

    /**
     * Cuánto cambiaron sus ventas contra el periodo anterior, en porcentaje.
     */
    public function variacionDeVentas(): ?int
    {
        return Indicador::cambio($this->cifras?->ventasCentavos, $this->cifras?->ventasAnterioresCentavos);
    }

    public function conVentas(): bool
    {
        return $this->cifras?->ventasCentavos !== null;
    }
}
