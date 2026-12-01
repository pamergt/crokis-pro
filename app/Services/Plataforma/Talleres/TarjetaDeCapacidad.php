<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoTaller;

/**
 * La carga de un taller en la semana, o el motivo por el que no se puede medir.
 */
final readonly class TarjetaDeCapacidad
{
    /**
     * Si el taller no tiene datos que mostrar, `nota` dice por qué y el resto va en cero.
     *
     * @param  list<UsoDeTecnica>  $tecnicas
     * @param  int  $pedidosCaben  pedidos más que aguanta esta semana
     * @param  int  $entregasTarde  porcentaje de entregas tarde del último mes
     */
    public function __construct(
        public string $uuid,
        public string $nombre,
        public string $ubicacion,
        public string $iniciales,
        public EstadoTaller $estado,
        public ?string $nota = null,
        public ?SemaforoDeCapacidad $semaforo = null,
        public int $porcentaje = 0,
        public int $horasUsadas = 0,
        public int $horasDeCapacidad = 0,
        public int $pedidosCaben = 0,
        public int $pedidosDelMes = 0,
        public int $entregasTarde = 0,
        public array $tecnicas = [],
    ) {}

    public function conDatos(): bool
    {
        return $this->semaforo !== null;
    }

    public function horasLibres(): int
    {
        return max(0, $this->horasDeCapacidad - $this->horasUsadas);
    }

    /**
     * Qué decirle al equipo de Crokis sobre la carga de este taller.
     */
    public function lectura(): string
    {
        $libres = $this->horasLibres();

        return match ($this->semaforo) {
            SemaforoDeCapacidad::Saturado => "Está al tope: solo le quedan {$libres} h libres. Si le entra más trabajo, se atrasa.",
            SemaforoDeCapacidad::Ajustado => "Le queda poco margen ({$libres} h). Aguanta ".FormatoDeTaller::contar($this->pedidosCaben, 'pedido más', 'pedidos más').' sin apretarse.',
            default => "Tiene {$libres} h libres: le caben unos {$this->pedidosCaben} pedidos más esta semana.",
        };
    }
}
