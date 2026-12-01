<?php

namespace App\Enums;

/**
 * Tipo de movimiento de inventario. Los valores son los que acepta la columna
 * `tipo` de `inventario.movimientos`.
 *
 * Entrada suma y salida resta. El ajuste es un conteo: la cantidad que se
 * escribe es lo que hay y reemplaza la existencia.
 */
enum TipoDeMovimiento: string
{
    case Entrada = 'entrada';
    case Salida = 'salida';
    case Ajuste = 'ajuste';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Salida => 'Salida',
            self::Ajuste => 'Ajuste por conteo',
        };
    }

    /** Etiqueta del campo de cantidad: en un ajuste es lo contado, no lo que se suma o resta. */
    public function etiquetaDeCantidad(): string
    {
        return $this === self::Ajuste ? 'Cantidad contada' : 'Cantidad';
    }

    /** Qué se le cobra al taller o a un pedido, si el movimiento mueve dinero. */
    public function etiquetaDeCosto(): ?string
    {
        return match ($this) {
            self::Entrada => 'Costo de la compra',
            self::Salida => 'Costo que se carga al pedido',
            self::Ajuste => null,
        };
    }

    /**
     * La existencia que queda al aplicar `$cantidad` a `$existencia` (ambas en centésimas).
     * Puede dar negativo: una salida mayor que lo que hay, que no se debe registrar.
     */
    public function aplicar(int $existencia, int $cantidad): int
    {
        return match ($this) {
            self::Entrada => $existencia + $cantidad,
            self::Salida => $existencia - $cantidad,
            self::Ajuste => $cantidad,
        };
    }

    /**
     * Los motivos que admite, en el orden del selector.
     *
     * @return list<MotivoDeMovimiento>
     */
    public function motivos(): array
    {
        return match ($this) {
            self::Entrada => [MotivoDeMovimiento::Compra, MotivoDeMovimiento::DevolucionProduccion, MotivoDeMovimiento::ConteoFisico, MotivoDeMovimiento::Otro],
            self::Salida => [MotivoDeMovimiento::ConsumoPedido, MotivoDeMovimiento::Merma, MotivoDeMovimiento::Muestra, MotivoDeMovimiento::Otro],
            self::Ajuste => [MotivoDeMovimiento::ConteoFisico, MotivoDeMovimiento::CorreccionCaptura, MotivoDeMovimiento::Otro],
        };
    }

    public function motivoInicial(): MotivoDeMovimiento
    {
        return $this->motivos()[0];
    }

    public function admite(MotivoDeMovimiento $motivo): bool
    {
        return in_array($motivo, $this->motivos(), true);
    }

    /**
     * Valor del motivo → texto de pantalla, en el orden del selector.
     *
     * @return array<string, string>
     */
    public function opcionesDeMotivo(): array
    {
        $opciones = [];

        foreach ($this->motivos() as $motivo) {
            $opciones[$motivo->value] = $motivo->etiqueta();
        }

        return $opciones;
    }

    /**
     * Trazos del ícono (atributo `d` de dos <path>, lienzo de 24 × 24).
     *
     * @return array{0: string, 1: string}
     */
    public function trazos(): array
    {
        return match ($this) {
            self::Entrada => ['M12 20V6', 'm6 12 6-6 6 6'],
            self::Salida => ['M12 4v14', 'm6 12 6 6 6-6'],
            self::Ajuste => ['M4 8h13l-3-3', 'M20 16H7l3 3'],
        };
    }

    /** Clases del cuadro del ícono en el historial: fondo y color del trazo. */
    public function clasesDeIcono(): string
    {
        return match ($this) {
            self::Entrada => 'bg-exito-suave text-exito',
            self::Salida => 'bg-coral-suave text-coral-fuerte',
            self::Ajuste => 'bg-superficie text-tinta-suave',
        };
    }

    /** Clase del color de la cantidad en el historial. */
    public function claseDeCantidad(): string
    {
        return match ($this) {
            self::Entrada => 'text-exito',
            self::Salida => 'text-coral-fuerte',
            self::Ajuste => 'text-tinta-suave',
        };
    }
}
