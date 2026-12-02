<?php

namespace App\Services\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Models\Finanzas\Gasto;
use App\Services\Pedidos\PlazoDeEntrega;

/**
 * Un gasto como lo muestra la lista de Finanzas: fecha corta («9 dic»),
 * concepto, categoría, proveedor y monto. Un gasto anulado se sigue mostrando,
 * con su motivo.
 */
final readonly class FilaDeGasto
{
    public function __construct(
        public string $uuid,
        public string $fecha,
        public string $concepto,
        public CategoriaDeGasto $categoria,
        public ?string $proveedor,
        public ?string $nota,
        public int $montoCentavos,
        public bool $anulado,
        public ?string $motivoDeAnulacion,
        public ?string $anuladoEl,
    ) {}

    public static function de(Gasto $gasto, PlazoDeEntrega $plazo): self
    {
        return new self(
            uuid: $gasto->uuid,
            fecha: FechaCorta::de($gasto->fecha, $plazo),
            concepto: $gasto->concepto,
            categoria: $gasto->categoria,
            proveedor: $gasto->proveedor,
            nota: $gasto->nota,
            montoCentavos: $gasto->monto_centavos,
            anulado: $gasto->estaAnulado(),
            motivoDeAnulacion: $gasto->motivo_anulacion,
            anuladoEl: $gasto->anulado_at !== null ? $plazo->fechaCorta($gasto->anulado_at) : null,
        );
    }
}
