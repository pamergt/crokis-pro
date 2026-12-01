<?php

namespace App\Enums;

/**
 * Cómo está un insumo frente a su punto de reorden. No se guarda: sale de la
 * existencia y del punto de reorden.
 */
enum EstadoDeInsumo: string
{
    case Ok = 'ok';
    case Bajo = 'bajo';
    case Agotado = 'agotado';

    /**
     * Agotado si no queda nada; bajo si llegó al punto de reorden o está por debajo.
     */
    public static function de(float $existencia, float $puntoReorden): self
    {
        return match (true) {
            $existencia <= 0 => self::Agotado,
            $existencia <= $puntoReorden => self::Bajo,
            default => self::Ok,
        };
    }

    /**
     * ¿Pasar de `$antes` a este estado merece un aviso? Sí al caer de «ok» a bajo
     * o agotado, y al agotarse lo que ya estaba bajo; no si sigue igual o mejora.
     */
    public function mereceAvisoDesde(self $antes): bool
    {
        return match ($this) {
            self::Ok => false,
            self::Bajo => $antes === self::Ok,
            self::Agotado => $antes !== self::Agotado,
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Ok => 'OK',
            self::Bajo => 'Bajo',
            self::Agotado => 'Agotado',
        };
    }

    /**
     * Colores de la píldora del diseño: fondo y texto.
     *
     * @return array{bg: string, fg: string}
     */
    public function colores(): array
    {
        return match ($this) {
            self::Ok => ['bg' => '#EEF9F3', 'fg' => '#2E9E6B'],
            self::Bajo => ['bg' => '#FEF7EA', 'fg' => '#A5690A'],
            self::Agotado => ['bg' => '#FFF0EC', 'fg' => '#C4462A'],
        };
    }

    /** Color de la existencia en la lista: solo se destaca lo que preocupa. */
    public function claseDeTexto(): string
    {
        return match ($this) {
            self::Ok => 'text-tinta',
            self::Bajo => 'text-ambar-fuerte',
            self::Agotado => 'text-coral-fuerte',
        };
    }

    public function claseDeBarra(): string
    {
        return match ($this) {
            self::Ok => 'bg-exito',
            self::Bajo => 'bg-ambar-fuerte',
            self::Agotado => 'bg-coral-fuerte',
        };
    }

    /** Punto de color del chip de estado. */
    public function claseDePunto(): string
    {
        return match ($this) {
            self::Ok => 'bg-exito',
            self::Bajo => 'bg-ambar',
            self::Agotado => 'bg-coral',
        };
    }

    /** Fondo de la fila o tarjeta del insumo. */
    public function claseDeFondo(): string
    {
        return match ($this) {
            self::Ok => 'bg-white',
            self::Bajo => 'bg-[#FFFDF8]',
            self::Agotado => 'bg-[#FFFAF8]',
        };
    }

    /** Borde de la tarjeta del insumo en móvil. */
    public function claseDeBorde(): string
    {
        return match ($this) {
            self::Ok => 'border-borde',
            self::Bajo => 'border-ambar-borde',
            self::Agotado => 'border-coral-borde',
        };
    }

    /** Caja de «Cómo queda el stock»: el teal es el color de lo que está bien. */
    public function claseDeCajaDeResultado(): string
    {
        return match ($this) {
            self::Ok => 'bg-superficie-clara border-primario-linea',
            self::Bajo => 'bg-[#FFFDF8] border-ambar-borde',
            self::Agotado => 'bg-[#FFFAF8] border-coral-borde',
        };
    }

    public function claseDeTextoDeResultado(): string
    {
        return match ($this) {
            self::Ok => 'text-primario',
            self::Bajo => 'text-ambar-fuerte',
            self::Agotado => 'text-coral-fuerte',
        };
    }

    public function claseDeBarraDeResultado(): string
    {
        return match ($this) {
            self::Ok => 'bg-primario',
            self::Bajo => 'bg-ambar-fuerte',
            self::Agotado => 'bg-coral-fuerte',
        };
    }
}
