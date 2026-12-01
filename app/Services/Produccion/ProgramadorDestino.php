<?php

namespace App\Services\Produccion;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Str;
use Throwable;

/**
 * A dónde se propone llevar un trabajo. El navegador manda una «columna» de
 * texto (`dia|2026-12-14`, `maquina|<uuid>` o `bandeja`); acá se lee con
 * cuidado, porque es una propuesta y no una orden: el programador la valida.
 */
final readonly class ProgramadorDestino
{
    public const BANDEJA = 'bandeja';

    public const DIA = 'dia';

    public const MAQUINA = 'maquina';

    private function __construct(
        public string $tipo,
        public ?CarbonImmutable $fecha = null,
        public ?string $maquina = null,
    ) {}

    public static function bandeja(): self
    {
        return new self(self::BANDEJA);
    }

    public static function dia(CarbonImmutable $fecha): self
    {
        return new self(self::DIA, $fecha->startOfDay());
    }

    public static function maquina(string $uuid): self
    {
        return new self(self::MAQUINA, maquina: $uuid);
    }

    /**
     * La columna que mandó el navegador, o nulo si no es una que existe.
     */
    public static function desde(string $columna, DateTimeZone|string $zona): ?self
    {
        if ($columna === self::BANDEJA) {
            return self::bandeja();
        }

        [$tipo, $valor] = array_pad(explode('|', $columna, 2), 2, '');

        if ($tipo === self::MAQUINA && Str::isUuid($valor)) {
            return self::maquina($valor);
        }

        if ($tipo === self::DIA && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1) {
            try {
                $fecha = CarbonImmutable::createFromFormat('!Y-m-d', $valor, $zona);
            } catch (Throwable) {
                return null;
            }

            // Una fecha imposible (2026-02-31) se desborda: no es una columna que exista.
            return $fecha !== false && $fecha->format('Y-m-d') === $valor ? self::dia($fecha) : null;
        }

        return null;
    }

    /**
     * El texto de la columna, para los atributos `data-columna` de la pantalla.
     */
    public static function columnaDelDia(CarbonImmutable $fecha): string
    {
        return self::DIA.'|'.$fecha->toDateString();
    }

    public static function columnaDeLaMaquina(string $uuid): string
    {
        return self::MAQUINA.'|'.$uuid;
    }
}
