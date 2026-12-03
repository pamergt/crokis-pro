<?php

namespace Database\Seeders\VisonDigital;

use Carbon\CarbonImmutable;

/**
 * Los trabajos de producción de los pedidos de una sucursal: lo ya terminado
 * (para el historial y el uso de las máquinas), lo que se está haciendo hoy y
 * lo que falta, repartido en los próximos días según lo que cabe en cada
 * máquina. Una sucursal con `sobrecarga` mayor que 1 acepta más horas por día
 * de las que sus máquinas dan: es la que anda atrasada.
 *
 * Un trabajo sin máquina ni fecha es de la bandeja «sin asignar»; un pedido
 * aprobado a veces ya tiene el suyo esperando.
 */
final class AgendaDeProduccion
{
    /** @var array<int, array<string, int>> máquina → día (AAAA-MM-DD) → horas ya programadas */
    private array $carga = [];

    public function __construct(
        private readonly Plaza $plaza,
        private readonly float $sobrecarga,
        private readonly float $rendimiento,
    ) {}

    /**
     * Las filas de `produccion.programaciones` de un pedido (sin `pedido_id`).
     *
     * @return list<array<string, mixed>>
     */
    public function trabajosDe(PedidoPlaneado $pedido, Cronologia $cronologia): array
    {
        if ($pedido->estado === 'aprobado') {
            if (! $this->azar()->chance(0.6)) {
                return [];
            }

            $horas = $this->horasPorTecnica($pedido);

            return [$this->fila(null, null, $horas === [] ? 4 : max($horas), 'pendiente', null, $cronologia->aprobado ?? $pedido->creado)];
        }

        if (! $pedido->entroAProduccion()) {
            return [];
        }

        $filas = [];

        foreach ($this->horasPorTecnica($pedido) as $tecnica => $horas) {
            $maquina = $this->maquinaPara($tecnica);

            if ($maquina === null) {
                continue;
            }

            $filas = [...$filas, ...match ($pedido->estado) {
                'en_produccion' => $this->enCurso($pedido, $cronologia, $maquina, $horas),
                default => $this->terminados($pedido, $cronologia, $maquina, $horas),
            }];
        }

        return $filas;
    }

    /**
     * Lo ya hecho: trabajos terminados entre que entró a producción y quedó listo.
     *
     * @return list<array<string, mixed>>
     */
    private function terminados(PedidoPlaneado $pedido, Cronologia $cronologia, MaquinaSembrada $maquina, int $horas): array
    {
        $dia = $this->habil($cronologia->produccion->startOfDay(), 1);
        $fin = $cronologia->listo->startOfDay();
        $filas = [];

        foreach ($this->trozos($horas, $maquina) as $trozo) {
            $filas[] = $this->fila($maquina, $dia->min($fin), $trozo, 'terminada', $this->operarioLibre(), $cronologia->produccion, $cronologia->listo);
            $dia = $this->habil($dia->addDay(), 1);
        }

        return $filas;
    }

    /**
     * Un pedido en producción: lo que ya se hizo, lo que se hace hoy y lo que
     * falta. Si ya pasó su fecha de entrega, su trabajo quedó trabado en el día
     * que debía terminar.
     *
     * @return list<array<string, mixed>>
     */
    private function enCurso(PedidoPlaneado $pedido, Cronologia $cronologia, MaquinaSembrada $maquina, int $horas): array
    {
        $hoy = $this->plaza->hoy();
        $filas = [];
        $restante = $horas;

        if ($pedido->atrasado) {
            $trabado = $this->habil($pedido->entrega->subDays($this->azar()->entre(1, 3)), -1)->max($cronologia->produccion->startOfDay());
            $primero = min($horas, max(2, $maquina->capacidadDelDia(2)));
            $filas[] = $this->fila($maquina, $trabado, $primero, 'en_curso', $this->operarioPrincipal(), $cronologia->produccion);
            $restante -= $primero;
        } elseif ($horas > 3 && $this->azar()->chance(0.45)) {
            $hecho = (int) ceil($horas * 0.35);
            $filas[] = $this->fila($maquina, $this->habil($hoy->subDay(), -1), $hecho, 'terminada', $this->operarioLibre(), $cronologia->produccion, $hoy->subDay()->setTime(17, 0));
            $restante -= $hecho;
        }

        foreach ($this->colocar($maquina, $hoy, $restante) as $posicion => [$dia, $partes]) {
            $estado = $posicion === 0 && $dia->equalTo($hoy) && ! $pedido->atrasado ? 'en_curso' : 'pendiente';
            $filas[] = $this->fila($maquina, $dia, $partes, $estado, $this->operarioPrincipal(), $cronologia->produccion);
        }

        return $filas;
    }

    /**
     * Reparte `$horas` en los días a partir de `$desde`, en los que todavía hay
     * lugar (la capacidad del día por la sobrecarga de la sucursal).
     *
     * @return list<array{0: CarbonImmutable, 1: int}>
     */
    private function colocar(MaquinaSembrada $maquina, CarbonImmutable $desde, int $horas): array
    {
        $partes = [];
        $dia = $this->habil($desde, 1);

        for ($vueltas = 0; $horas > 0 && $vueltas < 90; $vueltas++) {
            $clave = $dia->toDateString();
            $tope = (int) floor($maquina->capacidadDelDia($dia->dayOfWeekIso) * $this->sobrecarga);
            $libre = $tope - ($this->carga[$maquina->id][$clave] ?? 0);

            // No se parte un trabajo en pedacitos de una hora: si el día casi no tiene lugar, se pasa al siguiente.
            if ($libre >= min($horas, 3)) {
                $parte = min($horas, $libre);
                $this->carga[$maquina->id][$clave] = ($this->carga[$maquina->id][$clave] ?? 0) + $parte;
                $partes[] = [$dia, $parte];
                $horas -= $parte;
            }

            $dia = $this->habil($dia->addDay(), 1);
        }

        return $partes;
    }

    /**
     * Horas que pide cada técnica del pedido: piezas entre lo que rinde la
     * máquina, con holgura para preparar, secar y revisar.
     *
     * @return array<string, int>
     */
    private function horasPorTecnica(PedidoPlaneado $pedido): array
    {
        $horas = [];

        foreach ($pedido->renglones as $renglon) {
            $maquina = $this->maquinaPara($renglon->servicio->tecnica);

            if ($maquina === null) {
                continue;
            }

            $horas[$renglon->servicio->tecnica] = ($horas[$renglon->servicio->tecnica] ?? 0)
                + (int) ceil($renglon->cantidad / max(1, $maquina->piezasPorHora * $this->rendimiento));
        }

        // Cada técnica lleva además su preparación: montar marcos, cargar el diseño, probar.
        return array_map(fn (int $h): int => max(1, $h + $this->azar()->entre(1, 3)), $horas);
    }

    /**
     * Una máquina activa de la técnica, con más probabilidad la que más horas da por semana.
     */
    private function maquinaPara(string $tecnica): ?MaquinaSembrada
    {
        $pesos = [];

        foreach ($this->plaza->maquinas as $posicion => $maquina) {
            if ($maquina->activa && $maquina->tecnica === $tecnica) {
                $pesos[$posicion] = $maquina->capacidadSemanal();
            }
        }

        return $pesos === [] ? null : $this->plaza->maquinas[$this->azar()->ponderado($pesos)];
    }

    /**
     * Parte las horas en trozos que quepan en un día de la máquina (y en las 24 horas de la base).
     *
     * @return list<int>
     */
    private function trozos(int $horas, MaquinaSembrada $maquina): array
    {
        $maximo = max(2, min(24, $maquina->capacidadDelDia(2)));
        $trozos = [];

        while ($horas > 0) {
            $trozos[] = min($horas, $maximo);
            $horas -= $maximo;
        }

        return $trozos;
    }

    /**
     * El día hábil más cercano: el domingo el taller está cerrado.
     */
    private function habil(CarbonImmutable $dia, int $sentido): CarbonImmutable
    {
        return $dia->dayOfWeekIso === 7 ? $dia->addDays($sentido) : $dia;
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(?MaquinaSembrada $maquina, ?CarbonImmutable $fecha, int $horas, string $estado, ?int $responsable, CarbonImmutable $creado, ?CarbonImmutable $cierre = null): array
    {
        // Lo terminado y lo trabado pasó antes; lo pendiente, después: el domingo no se trabaja.
        $fecha = $fecha === null ? null : $this->habil($fecha, $estado === 'pendiente' ? 1 : -1);

        return [
            'taller_id' => $this->plaza->taller->getKey(),
            'maquina_id' => $maquina?->id,
            'responsable_id' => $responsable,
            'fecha' => $fecha?->toDateString(),
            'horas' => max(1, min(24, $horas)),
            'estado' => $estado,
            'created_at' => $creado->toIso8601String(),
            'updated_at' => ($cierre ?? $creado)->toIso8601String(),
        ];
    }

    /** Quien tiene las tareas pendientes de la sucursal. */
    private function operarioPrincipal(): int
    {
        return $this->plaza->personal->operarios[0];
    }

    /** De lo ya terminado, algo hizo cada operario. */
    private function operarioLibre(): int
    {
        return $this->azar()->chance(0.6) ? $this->plaza->personal->operarios[0] : $this->plaza->personal->operarios[1] ?? $this->plaza->personal->operarios[0];
    }

    private function azar(): Azar
    {
        return $this->plaza->azar;
    }
}
