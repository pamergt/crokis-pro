<?php

namespace Database\Seeders\VisionDigital;

/**
 * Las personas de una sucursal por rol, con sus ids. El operario principal es
 * quien tiene las tareas de producción pendientes.
 */
final readonly class PersonalDeSucursal
{
    /**
     * @param  list<int>  $ventas
     * @param  list<int>  $operarios
     * @param  array<int, string>  $nombres  id → nombre
     */
    public function __construct(
        public int $direccion,
        public int $gerente,
        public ?int $regional,
        public array $ventas,
        public array $operarios,
        public array $nombres,
    ) {}

    /**
     * Quienes reciben los avisos del taller: gerencia, dirección y, si hay, la regional.
     *
     * @return list<int>
     */
    public function destinatariosDeAvisos(): array
    {
        return array_values(array_filter([$this->gerente, $this->direccion, $this->regional]));
    }
}
