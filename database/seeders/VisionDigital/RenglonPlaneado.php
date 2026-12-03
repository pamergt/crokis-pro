<?php

namespace Database\Seeders\VisionDigital;

/**
 * Un renglón de un pedido por sembrar: un servicio, cuántas piezas y a cuánto.
 */
final readonly class RenglonPlaneado
{
    /**
     * @param  array<string, string>  $especificacion
     * @param  array<string, int>  $tallas
     */
    public function __construct(
        public ServicioDelCatalogo $servicio,
        public string $descripcion,
        public string $tecnicaDetalle,
        public int $cantidad,
        public int $precioUnitarioCentavos,
        public ?int $precioEspecialCentavos,
        public array $especificacion,
        public array $tallas,
    ) {}

    /** Lo que se cobra por pieza: el especial si lo hay. */
    public function precioAplicadoCentavos(): int
    {
        return $this->precioEspecialCentavos ?? $this->precioUnitarioCentavos;
    }

    public function totalCentavos(): int
    {
        return $this->cantidad * $this->precioAplicadoCentavos();
    }
}
