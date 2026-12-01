<?php

namespace App\Services\Reportes;

use App\Services\Clientes\FormatoDeDinero;

/**
 * Una cifra grande de Reportes con su variación contra el periodo anterior.
 * El valor es nulo cuando no hay con qué calcularlo (sin pedidos en el periodo).
 */
final readonly class Indicador
{
    public const DINERO = 'dinero';

    public const NUMERO = 'numero';

    public const PORCENTAJE = 'porcentaje';

    /**
     * @param  self::DINERO|self::NUMERO|self::PORCENTAJE  $tipo  Dinero viene en centavos.
     * @param  int|null  $variacion  Porcentaje contra el periodo anterior; nulo si no hay periodo comparable.
     */
    public function __construct(
        public string $etiqueta,
        public string $tipo,
        public ?int $valor,
        public ?int $variacion,
    ) {}

    /**
     * Cuánto cambió `$actual` contra `$anterior`, en porcentaje redondeado.
     * Sin un periodo anterior con valor no hay contra qué comparar.
     */
    public static function cambio(?int $actual, ?int $anterior): ?int
    {
        if ($actual === null || $anterior === null || $anterior === 0) {
            return null;
        }

        return (int) round(($actual - $anterior) / $anterior * 100);
    }

    /**
     * La cifra como se lee en pantalla: «Q 305,200», «38», «91%» o «—».
     */
    public function texto(): string
    {
        if ($this->valor === null) {
            return '—';
        }

        return match ($this->tipo) {
            self::DINERO => FormatoDeDinero::entero($this->valor),
            self::PORCENTAJE => $this->valor.'%',
            default => number_format($this->valor),
        };
    }
}
