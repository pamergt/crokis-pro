<?php

namespace App\Support\Tenencia;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use Illuminate\Support\Facades\DB;

/**
 * A qué datos puede llegar la ejecución actual.
 *
 * - Ámbito `taller`: solo las filas del taller elegido.
 * - Ámbito `plataforma`: todas (panel admin, consola, colas).
 * - Sin ámbito: ninguna fila de las tablas por taller.
 *
 * El mismo valor se aplica en dos capas: el scope global de Eloquent
 * (AlcanceTaller) y las políticas de Row-Level Security de PostgreSQL,
 * que leen `app.ambito` y `app.taller_id` de la conexión.
 */
final class ContextoTaller
{
    public const AMBITO_TALLER = 'taller';

    public const AMBITO_PLATAFORMA = 'plataforma';

    private ?string $ambito = null;

    private ?Taller $taller = null;

    private ?Membresia $membresia = null;

    private bool $conexionSincronizada = false;

    public function usarTaller(Taller $taller, ?Membresia $membresia = null): void
    {
        $this->ambito = self::AMBITO_TALLER;
        $this->taller = $taller;
        $this->membresia = $membresia;

        $this->sincronizarConexion();
    }

    public function usarPlataforma(): void
    {
        $this->ambito = self::AMBITO_PLATAFORMA;
        $this->taller = null;
        $this->membresia = null;

        $this->sincronizarConexion();
    }

    public function limpiar(): void
    {
        $this->ambito = null;
        $this->taller = null;
        $this->membresia = null;

        if ($this->conexionSincronizada) {
            $this->sincronizarConexion();
        }
    }

    public function ambito(): ?string
    {
        return $this->ambito;
    }

    public function esPlataforma(): bool
    {
        return $this->ambito === self::AMBITO_PLATAFORMA;
    }

    public function tieneTaller(): bool
    {
        return $this->taller !== null;
    }

    public function taller(): ?Taller
    {
        return $this->taller;
    }

    public function tallerId(): ?int
    {
        return $this->taller?->getKey();
    }

    public function membresia(): ?Membresia
    {
        return $this->membresia;
    }

    /**
     * Ejecuta algo con acceso a todos los talleres y restaura el ámbito previo.
     *
     * @template T
     *
     * @param  callable(): T  $tarea
     * @return T
     */
    public function comoPlataforma(callable $tarea): mixed
    {
        return $this->conAmbitoTemporal(fn () => $this->usarPlataforma(), $tarea);
    }

    /**
     * Ejecuta algo limitado a un taller y restaura el ámbito previo.
     *
     * @template T
     *
     * @param  callable(): T  $tarea
     * @return T
     */
    public function comoTaller(Taller $taller, callable $tarea, ?Membresia $membresia = null): mixed
    {
        return $this->conAmbitoTemporal(fn () => $this->usarTaller($taller, $membresia), $tarea);
    }

    /**
     * Foto del ámbito actual, para devolverlo después con restaurar().
     *
     * @return array{0: ?string, 1: ?Taller, 2: ?Membresia}
     */
    public function instantanea(): array
    {
        return [$this->ambito, $this->taller, $this->membresia];
    }

    /**
     * @param  array{0: ?string, 1: ?Taller, 2: ?Membresia}  $instantanea
     */
    public function restaurar(array $instantanea): void
    {
        [$this->ambito, $this->taller, $this->membresia] = $instantanea;

        $this->sincronizarConexion();
    }

    /**
     * Vuelve a aplicar el ámbito cuando la conexión se abre o se reabre.
     */
    public function reaplicarEnConexion(): void
    {
        if ($this->ambito !== null) {
            $this->sincronizarConexion();
        }
    }

    /**
     * @template T
     *
     * @param  callable(): void  $cambiar
     * @param  callable(): T  $tarea
     * @return T
     */
    private function conAmbitoTemporal(callable $cambiar, callable $tarea): mixed
    {
        $previo = $this->instantanea();

        $cambiar();

        try {
            return $tarea();
        } finally {
            $this->restaurar($previo);
        }
    }

    private function sincronizarConexion(): void
    {
        // Sin conexión abierta no hay nada que sincronizar todavía: el
        // ámbito se aplica cuando se abra (evento ConnectionEstablished).
        if (DB::getConnections() === []) {
            return;
        }

        DB::select(
            "select set_config('app.ambito', ?, false), set_config('app.taller_id', ?, false)",
            [(string) $this->ambito, (string) $this->tallerId()],
        );

        $this->conexionSincronizada = true;
    }
}
