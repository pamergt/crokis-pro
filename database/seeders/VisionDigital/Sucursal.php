<?php

namespace Database\Seeders\VisonDigital;

/**
 * Una sucursal de Visón Digital tal como la describe la constante
 * `DemoVisonDigitalSeeder::SUCURSALES`. Cada una será un taller de Crokis.
 */
final readonly class Sucursal
{
    /**
     * @param  array<string, mixed>  $taller  datos del perfil del taller (nombre, dirección, teléfono…)
     * @param  list<string>  $tecnicas  claves de las técnicas que trabaja
     * @param  array<string, mixed>  $volumen  cuánto vende, con qué tendencia y qué le pasa hoy
     */
    public function __construct(
        public string $clave,
        public array $taller,
        public array $tecnicas,
        public array $volumen,
    ) {}

    /**
     * @param  array{taller: array<string, mixed>, tecnicas: list<string>, volumen: array<string, mixed>}  $datos
     */
    public static function desde(string $clave, array $datos): self
    {
        return new self($clave, $datos['taller'], $datos['tecnicas'], $datos['volumen']);
    }

    public function nombre(): string
    {
        return $this->taller['nombre'];
    }

    public function ofrece(string $tecnica): bool
    {
        return in_array($tecnica, $this->tecnicas, true);
    }
}
