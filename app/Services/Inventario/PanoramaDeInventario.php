<?php

namespace App\Services\Inventario;

use App\Enums\EstadoDeInsumo;

/**
 * Todo lo que necesita la lista de inventario, calculado de una vez: los
 * totales y los conteos de los chips (siempre de todo el inventario), el
 * bloque de alertas y las filas que quedan con el filtro, la categoría y la
 * búsqueda que eligió la persona.
 */
final readonly class PanoramaDeInventario
{
    /**
     * @param  array<string, int>  $conteos  «todos», «ok», «bajo» y «agotado»
     * @param  list<FilaDeInsumo>  $alertas  bajos y agotados con el aviso encendido, el más escaso primero
     * @param  list<FilaDeInsumo>  $filas  los que pasan el filtro, por categoría y nombre
     * @param  string|null  $primerInsumo  uuid con el que abre «Registrar entrada o salida»
     */
    public function __construct(
        public int $insumos,
        public int $valorCentavos,
        public array $conteos,
        public array $alertas,
        public array $filas,
        public ?string $primerInsumo,
    ) {}

    /** El taller todavía no cargó ningún insumo. */
    public function vacio(): bool
    {
        return $this->insumos === 0;
    }

    public function sinResultados(): bool
    {
        return $this->insumos > 0 && $this->filas === [];
    }

    /**
     * «5 insumos bajos y 1 agotado», «1 insumo agotado»…
     */
    public function tituloDeAlertas(): string
    {
        $agotados = $this->contarAlertas(EstadoDeInsumo::Agotado);
        $bajos = $this->contarAlertas(EstadoDeInsumo::Bajo);

        return match (true) {
            $agotados > 0 && $bajos > 0 => ($bajos === 1 ? '1 insumo bajo' : "{$bajos} insumos bajos").' y '.($agotados === 1 ? '1 agotado' : "{$agotados} agotados"),
            $agotados > 0 => $agotados === 1 ? '1 insumo agotado' : "{$agotados} insumos agotados",
            default => $bajos === 1 ? '1 insumo por debajo del punto de reorden' : "{$bajos} insumos por debajo del punto de reorden",
        };
    }

    /**
     * El estado que filtra «Ver solo los bajos»: los bajos y, si solo hay agotados, los agotados.
     */
    public function estadoDelAtajo(): EstadoDeInsumo
    {
        return $this->contarAlertas(EstadoDeInsumo::Bajo) > 0 ? EstadoDeInsumo::Bajo : EstadoDeInsumo::Agotado;
    }

    private function contarAlertas(EstadoDeInsumo $estado): int
    {
        return count(array_filter($this->alertas, static fn (FilaDeInsumo $fila): bool => $fila->estado === $estado));
    }
}
