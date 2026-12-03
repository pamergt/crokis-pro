<?php

namespace Database\Seeders\VisionDigital;

/**
 * Una sucursal de Visión Digital tal como la describe la constante
 * `DemoVisionDigitalSeeder::SUCURSALES`. Cada una será un taller de Crokis.
 */
final readonly class Sucursal
{
    /**
     * @param  array<string, mixed>  $taller  datos del perfil del taller (nombre, dirección, teléfono…)
     * @param  list<string>  $tecnicas  claves de las técnicas que trabaja
     * @param  array{semana: array{0: string, 1: string}, sabado: array{0: string, 1: string}|null}  $jornada  horario de atención y de producción
     * @param  array<string, mixed>  $volumen  cuánto vende, con qué tendencia y qué le pasa hoy
     */
    public function __construct(
        public string $clave,
        public array $taller,
        public array $tecnicas,
        public array $jornada,
        public array $volumen,
    ) {}

    /**
     * @param  array{taller: array<string, mixed>, tecnicas: list<string>, jornada: array{semana: array{0: string, 1: string}, sabado: array{0: string, 1: string}|null}, volumen: array<string, mixed>}  $datos
     */
    public static function desde(string $clave, array $datos): self
    {
        return new self($clave, $datos['taller'], $datos['tecnicas'], $datos['jornada'], $datos['volumen']);
    }

    public function nombre(): string
    {
        return $this->taller['nombre'];
    }

    public function ofrece(string $tecnica): bool
    {
        return in_array($tecnica, $this->tecnicas, true);
    }

    /** Una planta de producción (no una tienda de mostrador). */
    public function esPlanta(): bool
    {
        return $this->clave === 'planta';
    }

    /**
     * Las horas enteras en que se atiende ese día de la semana ISO: la primera y la
     * última (exclusiva). El domingo cierra; «07:30» abre a las 8 y «17:30» cierra a las 17.
     *
     * @return array{0: int, 1: int}
     */
    public function horasDeAtencion(int $diaIso): array
    {
        $tramo = $diaIso === 6 ? $this->jornada['sabado'] : $this->jornada['semana'];

        if ($diaIso === 7 || $tramo === null) {
            return [0, 0];
        }

        return [(int) ceil((int) substr($tramo[0], 0, 2) + (int) substr($tramo[0], 3, 2) / 60), intdiv((int) substr($tramo[1], 0, 2) * 60 + (int) substr($tramo[1], 3, 2), 60)];
    }
}
