<?php

namespace App\Models\Plataforma;

use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Factura de la suscripción del taller a Crokis.
 *
 * @property int $id
 * @property string $uuid
 * @property int $numero correlativo de toda la plataforma (lo da la base al crear la factura)
 * @property int $taller_id
 * @property int|null $suscripcion_id
 * @property Carbon $fecha
 * @property string $concepto
 * @property string|null $nit
 * @property Carbon|null $periodo_inicia_el
 * @property Carbon|null $periodo_termina_el
 * @property int $descuento_centavos lo que descontó el cupón del precio de lista (el subtotal ya lo trae descontado)
 * @property string|null $cupon_codigo
 * @property int $subtotal_centavos
 * @property int $iva_centavos
 * @property int $total_centavos
 * @property string $estado pendiente | pagada | anulada
 * @property Carbon|null $pagada_at
 * @property string|null $pdf_ruta
 */
class Factura extends Model
{
    use PerteneceATaller, TieneUuid;

    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'pagada' => 'Pagada',
        'anulada' => 'Anulada',
    ];

    protected $table = 'plataforma.facturas';

    /** @var list<string> */
    protected $fillable = [
        'taller_id', 'suscripcion_id', 'fecha', 'concepto', 'nit', 'subtotal_centavos',
        'iva_centavos', 'total_centavos', 'estado', 'pagada_at', 'pdf_ruta',
        'periodo_inicia_el', 'periodo_termina_el', 'descuento_centavos', 'cupon_codigo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'periodo_inicia_el' => 'date',
            'periodo_termina_el' => 'date',
            'pagada_at' => 'datetime',
        ];
    }

    /**
     * El número como se ve en la factura: «CRK-000123».
     */
    public function numeroImpreso(): string
    {
        return sprintf('CRK-%06d', $this->numero);
    }
}
