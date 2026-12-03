<?php

namespace Database\Seeders\VisionDigital;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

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

    /** Horas de preparación que pide cada técnica antes de producir: placas y registro, perfil de color, material. */
    private const PREPARACION = ['offset' => [2, 4], 'digital' => [0, 1], 'gran_formato' => [0, 2], 'acabados' => [0, 1]];

    /** Rendimiento que se supone si una técnica no lo trae. */
    private const RENDIMIENTO_BASE = 0.2;

    /** Qué parte de las piezas por hora de una máquina de acabado rinde en un pedido (cortar, plegar y laminar piden sus vueltas). */
    private const RENDIMIENTO_DE_ACABADO = 0.25;

    /** De los pedidos que están en producción, qué parte ya avanzó en los días de esta semana que pasaron. */
    private const AVANCE_DE_LA_SEMANA = 0.7;

    /** El tipo de máquina en que se hacen las planchas de los trabajos offset. */
    private const PLANCHAS = 'Procesadora de planchas (CTP)';

    /**
     * @param  array<string, float>  $rendimiento  técnica → qué parte de las piezas por hora de la máquina rinde de verdad
     */
    public function __construct(
        private readonly Plaza $plaza,
        private readonly float $sobrecarga,
        private readonly array $rendimiento,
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

            $horas = $this->horasPorMaquina($pedido);

            return [$this->fila(null, null, $horas === [] ? 4 : max($horas), 'pendiente', null, $cronologia->aprobado ?? $pedido->creado)];
        }

        if (! $pedido->entroAProduccion()) {
            return [];
        }

        $filas = [];

        foreach ($this->horasPorMaquina($pedido) as $tipo => $horas) {
            $maquina = $this->maquinaPara($tipo);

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
        }

        // Lo que ya se hizo en lo que va de la semana, desde que el pedido entró a producción.
        if ($restante > 3 && $this->azar()->chance(self::AVANCE_DE_LA_SEMANA)) {
            foreach ($this->colocarAtras($maquina, $cronologia, $hoy, (int) ceil($restante * $this->azar()->entre(25, 45) / 100)) as [$dia, $partes]) {
                $filas[] = $this->fila($maquina, $dia, $partes, 'terminada', $this->operarioLibre(), $cronologia->produccion, $dia->setTime(17, 0));
                $restante -= $partes;
            }
        }

        foreach ($this->colocar($maquina, $hoy, $restante) as $posicion => [$dia, $partes]) {
            $estado = $posicion === 0 && $dia->equalTo($hoy) && ! $pedido->atrasado ? 'en_curso' : 'pendiente';
            $filas[] = $this->fila($maquina, $dia, $partes, $estado, $this->operarioPrincipal(), $cronologia->produccion);
        }

        return $filas;
    }

    /**
     * Reparte `$horas` ya trabajadas en los días de esta semana anteriores a hoy (sin pasar antes de que el
     * pedido entrara a producción), en los que todavía había lugar.
     *
     * @return list<array{0: CarbonImmutable, 1: int}>
     */
    private function colocarAtras(MaquinaSembrada $maquina, Cronologia $cronologia, CarbonImmutable $hoy, int $horas): array
    {
        $partes = [];
        $dia = $hoy->startOfWeek(CarbonInterface::MONDAY)->max($cronologia->produccion->startOfDay());

        for (; $horas > 0 && $dia->lessThan($hoy); $dia = $dia->addDay()) {
            $clave = $dia->toDateString();
            $tope = (int) floor($maquina->capacidadDelDia($dia->dayOfWeekIso) * $this->sobrecarga);
            $libre = $tope - ($this->carga[$maquina->id][$clave] ?? 0);

            if ($libre > 0 && $libre >= min($horas, 2, $tope)) {
                $parte = min($horas, $libre);
                $this->carga[$maquina->id][$clave] = ($this->carga[$maquina->id][$clave] ?? 0) + $parte;
                $partes[] = [$dia, $parte];
                $horas -= $parte;
            }
        }

        return $partes;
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
            if ($libre > 0 && $libre >= min($horas, 3, $tope)) {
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
     * Horas que pide cada tipo de máquina en el pedido: piezas entre lo que rinde la máquina
     * (por el esfuerzo del servicio), más la preparación de cada técnica. Un pedido con
     * litografía offset pasa antes por la procesadora de planchas, si la sucursal la tiene.
     *
     * @return array<string, int> tipo de máquina → horas
     */
    private function horasPorMaquina(PedidoPlaneado $pedido): array
    {
        $horas = [];
        $tecnicas = [];
        $conPlanchas = 0;

        foreach ($pedido->renglones as $renglon) {
            $servicio = $renglon->servicio;
            $maquina = $this->maquinaPara($servicio->maquina);

            if ($maquina === null) {
                continue;
            }

            $rendimiento = $this->rendimiento[$servicio->tecnica] ?? self::RENDIMIENTO_BASE;
            $tecnicas[$maquina->tipo] = $servicio->tecnica;
            $horas[$maquina->tipo] = ($horas[$maquina->tipo] ?? 0)
                + (int) ceil($servicio->esfuerzo * $renglon->cantidad / max(1, $maquina->piezasPorHora * $rendimiento));

            if ($servicio->tecnica === 'offset') {
                $conPlanchas++;
            }
        }

        // Cada tipo de máquina lleva además su preparación.
        foreach ($horas as $tipo => $h) {
            [$minimo, $maximo] = self::PREPARACION[$tecnicas[$tipo]] ?? [0, 1];
            $horas[$tipo] = max(1, $h + $this->azar()->entre($minimo, $maximo));
        }

        if ($conPlanchas > 0 && $this->maquinaPara(self::PLANCHAS) !== null) {
            $horas[self::PLANCHAS] = min(3, $conPlanchas);
        }

        return [...$horas, ...$this->horasDeAcabado($pedido, $horas)];
    }

    /**
     * Lo que el pedido pasa por acabados después de imprimir (cortar, plegar, laminar, encuadernar):
     * solo en los tipos de máquina que la sucursal tiene. Se suman las piezas de los renglones que pasan por ahí.
     *
     * @param  array<string, int>  $yaPedidas  las horas de impresión, para no repetir un tipo de máquina
     * @return array<string, int> tipo de máquina → horas
     */
    private function horasDeAcabado(PedidoPlaneado $pedido, array $yaPedidas): array
    {
        $piezas = [];

        foreach ($pedido->renglones as $renglon) {
            foreach ($renglon->servicio->despues as $tipo) {
                $piezas[$tipo] = ($piezas[$tipo] ?? 0) + $renglon->cantidad;
            }
        }

        $horas = [];

        foreach ($piezas as $tipo => $cantidad) {
            $maquina = $this->maquinaPara($tipo);

            if ($maquina === null || isset($yaPedidas[$maquina->tipo])) {
                continue;
            }

            $horas[$maquina->tipo] = max(1, (int) ceil($cantidad / max(1, $maquina->piezasPorHora * self::RENDIMIENTO_DE_ACABADO)));
        }

        return $horas;
    }

    /**
     * La máquina activa de ese tipo; si está parada, otra activa de su técnica (la sucursal se
     * las arregla con lo que tiene). Sin ninguna, el trabajo no se programa.
     */
    private function maquinaPara(string $tipo): ?MaquinaSembrada
    {
        $tecnica = null;

        foreach ($this->plaza->maquinas as $maquina) {
            if ($maquina->tipo === $tipo) {
                $tecnica = $maquina->tecnica;

                if ($maquina->activa) {
                    return $maquina;
                }
            }
        }

        foreach ($this->plaza->maquinas as $maquina) {
            if ($maquina->activa && $maquina->tecnica === $tecnica && $tecnica !== null) {
                return $maquina;
            }
        }

        return null;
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
