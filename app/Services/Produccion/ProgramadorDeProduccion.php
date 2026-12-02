<?php

namespace App\Services\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Auditoria\Bitacora;
use App\Services\Pedidos\FlujoDelPedido;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Las acciones que cambian la agenda de Producción: acomodar un trabajo en un
 * día y una máquina, moverlo, sacarlo de la agenda, y avanzarlo (iniciar y
 * terminar). Es el único camino: la pantalla propone y acá se decide.
 *
 * Reglas: solo se programan pedidos aprobados o en producción; nunca en una
 * máquina en mantenimiento ni en un día cerrado ni en uno que ya pasó. Sí se
 * puede pasar de la capacidad, pero se avisa. Un trabajo terminado no se mueve
 * y uno en curso no vuelve a la bandeja. Cada acción corre en una transacción,
 * con el trabajo leído con `lockForUpdate`, y deja una fila en la bitácora.
 *
 * Programar no cambia el estado del pedido (eso lo hace «Mandar a producción»
 * en Pedidos); cuando se termina el último trabajo de un pedido en producción,
 * el pedido pasa a «Listo».
 *
 * Los errores salen como `ValidationException` con la clave `movimiento`; la
 * autorización por permiso la hace quien llama.
 */
final class ProgramadorDeProduccion
{
    public const CLAVE_DE_ERROR = 'movimiento';

    public const HORAS_MINIMAS = 1;

    public const HORAS_MAXIMAS = 24;

    public function __construct(
        private readonly CargaDeProduccion $cargas,
        private readonly ProgramadorSugerencia $sugerencia,
        private readonly FlujoDelPedido $flujo,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Lleva un trabajo a donde propone el navegador: un día, una máquina o
     * la bandeja. Lo que falta (la máquina al soltarlo en un día, el día al
     * soltarlo en una máquina) lo completa la sugerencia.
     *
     * @throws ValidationException
     */
    public function mover(Taller $taller, string $trabajo, ProgramadorDestino $destino, CalendarioSemana $semana, Usuario $actor): ProgramadorResultado
    {
        return DB::transaction(function () use ($taller, $trabajo, $destino, $semana, $actor): ProgramadorResultado {
            $fila = $this->bloquear($taller, $trabajo);

            [$maquina, $fecha] = $this->resolver($taller, $fila, $destino, $semana);

            return $this->colocar($taller, $fila, $maquina, $fecha, $semana, $actor);
        });
    }

    /**
     * Acomoda un trabajo de la bandeja donde dice la sugerencia: la máquina
     * con más aire de su técnica, en el día con más hueco de la semana.
     *
     * @throws ValidationException
     */
    public function asignar(Taller $taller, string $trabajo, CalendarioSemana $semana, Usuario $actor): ProgramadorResultado
    {
        return DB::transaction(function () use ($taller, $trabajo, $semana, $actor): ProgramadorResultado {
            return $this->acomodar($taller, $this->bloquear($taller, $trabajo), $semana, $actor);
        });
    }

    /**
     * Crea la programación de un pedido que todavía no tiene (con las horas que
     * se indican) y la acomoda donde dice la sugerencia.
     *
     * @throws ValidationException
     */
    public function programarPedido(Taller $taller, string $pedido, int $horas, CalendarioSemana $semana, Usuario $actor): ProgramadorResultado
    {
        if ($horas < self::HORAS_MINIMAS || $horas > self::HORAS_MAXIMAS) {
            throw $this->error('Las horas tienen que ser un número entre '.self::HORAS_MINIMAS.' y '.self::HORAS_MAXIMAS.'.');
        }

        return DB::transaction(function () use ($taller, $pedido, $horas, $semana, $actor): ProgramadorResultado {
            $modelo = Str::isUuid($pedido)
                ? Pedido::query()->where('taller_id', $taller->getKey())->where('uuid', $pedido)->lockForUpdate()->first()
                : null;

            if ($modelo === null) {
                throw $this->error('Ese pedido ya no existe. Actualizá la pantalla.');
            }

            $this->exigirProgramable($modelo);

            $fila = new Programacion([
                'taller_id' => $taller->getKey(),
                'pedido_id' => $modelo->getKey(),
                'horas' => $horas,
                // Si el pedido ya tiene a alguien a cargo, el trabajo nuevo sigue con esa persona.
                'responsable_id' => Programacion::query()->where('pedido_id', $modelo->getKey())->whereNotNull('responsable_id')->orderBy('id')->value('responsable_id'),
            ]);
            $fila->forceFill(['estado' => EstadoDeProgramacion::Pendiente])->save();
            $fila->setRelation('pedido', $modelo);

            $this->registrar($fila, 'produccion.programada', "Programó {$horas} h de {$modelo->etiquetaNumero()}", ['horas' => $horas], $actor);

            return $this->acomodar($taller, $fila, $semana, $actor);
        });
    }

    /**
     * «Asignar automáticamente»: acomoda todos los trabajos de la bandeja, el
     * de entrega más cercana primero, cada uno con la carga que dejó el anterior.
     * Los pedidos sin horas programadas no entran: ahí hay que decir cuántas.
     */
    public function asignarTodos(Taller $taller, CalendarioSemana $semana, Usuario $actor): ProgramadorResultado
    {
        return DB::transaction(function () use ($taller, $semana, $actor): ProgramadorResultado {
            $hoy = CalendarioSemana::hoyDe($taller);
            $carga = $this->cargas->deLaSemana($taller, $semana);

            $trabajos = Programacion::query()
                ->where('taller_id', $taller->getKey())
                ->sinAsignar()
                ->whereHas('pedido', static fn ($pedidos) => $pedidos->whereIn('estado', Programacion::PEDIDOS_PROGRAMABLES))
                ->with('pedido.items.servicio.categoria')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->sortBy(static fn (Programacion $trabajo): string => $trabajo->pedido->fecha_entrega->toDateString().'|'.str_pad((string) $trabajo->getKey(), 12, '0', STR_PAD_LEFT));

            $acomodados = 0;
            $sinLugar = 0;
            $sinMockup = 0;
            $dias = [];

            foreach ($trabajos as $trabajo) {
                // Un pedido aprobado que todavía no puede entrar a producción (le falta el mockup) espera.
                if ($this->flujo->motivoParaEntrarAProduccion($trabajo->pedido) !== null) {
                    $sinMockup++;

                    continue;
                }

                $maquina = $this->sugerencia->maquina($carga, self::tecnicaDe($trabajo->pedido));
                $fecha = $this->sugerencia->dia($carga, $trabajo->horas, $hoy);

                if ($maquina === null || $fecha === null) {
                    $sinLugar++;

                    continue;
                }

                $this->guardar($trabajo, $maquina, $fecha, $actor, automatico: true);
                $carga->registrar($maquina, $fecha, $trabajo->horas);
                $dias[$fecha->toDateString()] = $fecha;
                $acomodados++;
            }

            $avisos = [];

            if ($trabajos->isEmpty()) {
                $avisos[] = 'No hay trabajos con horas para asignar.';
            }

            if ($sinLugar > 0) {
                $avisos[] = ($sinLugar === 1 ? 'Un trabajo no se pudo acomodar' : "{$sinLugar} trabajos no se pudieron acomodar").': no hay máquinas disponibles ni un día abierto con lugar en esta semana.';
            }

            if ($sinMockup > 0) {
                $avisos[] = ($sinMockup === 1 ? 'Un pedido espera' : "{$sinMockup} pedidos esperan").' el mockup aprobado del cliente para poder entrar a producción.';
            }

            foreach ($dias as $dia) {
                $avisos = [...$avisos, ...$this->avisosDelDia($carga, $dia)];
            }

            return new ProgramadorResultado($acomodados, $avisos);
        });
    }

    /**
     * Avanza una tarea de quien la tiene a cargo: pendiente → en curso →
     * terminada. Al terminar la última tarea de un pedido en producción, el
     * pedido pasa a «Listo».
     *
     * @throws ValidationException
     */
    public function avanzar(Taller $taller, string $trabajo, EstadoDeProgramacion $hacia, Usuario $actor): Programacion
    {
        return DB::transaction(function () use ($taller, $trabajo, $hacia, $actor): Programacion {
            $fila = $this->bloquear($taller, $trabajo);
            $pedido = Pedido::query()->where('taller_id', $taller->getKey())->whereKey($fila->pedido_id)->lockForUpdate()->first()
                ?? throw $this->error('Ese pedido ya no existe. Actualizá la pantalla.');

            if ($fila->responsable_id !== $actor->getKey()) {
                throw $this->error('Esta tarea la tiene a cargo otra persona.');
            }

            if ($fila->estado->siguiente() !== $hacia) {
                throw $this->error('Esta tarea ya está «'.mb_strtolower($fila->estado->etiqueta()).'»: actualizá la pantalla.');
            }

            if ($hacia === EstadoDeProgramacion::EnCurso) {
                $this->exigirIniciable($fila, $pedido);
            }

            $fila->forceFill(['estado' => $hacia])->save();

            $inicio = $hacia === EstadoDeProgramacion::EnCurso;
            $this->registrar(
                $fila,
                $inicio ? 'produccion.iniciada' : 'produccion.terminada',
                ($inicio ? 'Inició' : 'Terminó')." el trabajo de {$pedido->etiquetaNumero()}",
                ['estado' => $hacia->value],
                $actor,
                $pedido,
            );

            if (! $inicio) {
                $this->cerrarPedidoSiTermino($pedido, $actor);
            }

            return $fila;
        });
    }

    /**
     * A dónde va un trabajo: la máquina y el día que dejan sus datos y el destino propuesto.
     *
     * @return array{0: Maquina|null, 1: CarbonImmutable|null}
     */
    private function resolver(Taller $taller, Programacion $trabajo, ProgramadorDestino $destino, CalendarioSemana $semana): array
    {
        if ($destino->tipo === ProgramadorDestino::BANDEJA) {
            return [null, null];
        }

        $hoy = CalendarioSemana::hoyDe($taller);
        $carga = $this->cargas->deLaSemana($taller, $semana);
        $actual = $trabajo->maquina_id !== null ? Maquina::query()->where('taller_id', $taller->getKey())->find($trabajo->maquina_id) : null;
        $fecha = $trabajo->fecha !== null ? CarbonImmutable::parse($trabajo->fecha->toDateString(), $hoy->getTimezone()) : null;
        $pedido = $trabajo->pedido->loadMissing('items.servicio.categoria');

        if ($destino->tipo === ProgramadorDestino::DIA) {
            if (! $semana->contiene($destino->fecha)) {
                throw $this->error('Ese día no está en la semana que estás viendo.');
            }

            $maquina = $actual ?? $this->sugerencia->maquina($carga, self::tecnicaDe($pedido))
                ?? throw $this->error('No hay máquinas disponibles para programar este trabajo.');

            return [$maquina, $destino->fecha];
        }

        $maquina = Maquina::query()->where('taller_id', $taller->getKey())->where('uuid', $destino->maquina)->sharedLock()->first()
            ?? throw $this->error('Esa máquina ya no existe. Actualizá la pantalla.');

        $fecha ??= $this->sugerencia->dia($carga, $trabajo->horas, $hoy)
            ?? throw $this->error('No hay un día abierto con lugar en esta semana.');

        return [$maquina, $fecha];
    }

    /**
     * Pone el trabajo de la bandeja donde dice la sugerencia y avisa si pasa de la capacidad.
     */
    private function acomodar(Taller $taller, Programacion $trabajo, CalendarioSemana $semana, Usuario $actor): ProgramadorResultado
    {
        $carga = $this->cargas->deLaSemana($taller, $semana);
        $pedido = $trabajo->pedido->loadMissing('items.servicio.categoria');

        $maquina = $this->sugerencia->maquina($carga, self::tecnicaDe($pedido))
            ?? throw $this->error('No hay máquinas disponibles para programar este trabajo.');
        $fecha = $this->sugerencia->dia($carga, $trabajo->horas, CalendarioSemana::hoyDe($taller))
            ?? throw $this->error('No hay un día abierto con lugar en esa semana. Elegí una semana desde hoy.');

        return $this->colocar($taller, $trabajo, $maquina, $fecha, $semana, $actor);
    }

    /**
     * Valida el destino final, lo guarda y arma los avisos de capacidad.
     */
    private function colocar(Taller $taller, Programacion $trabajo, ?Maquina $maquina, ?CarbonImmutable $fecha, CalendarioSemana $semana, Usuario $actor): ProgramadorResultado
    {
        if ($trabajo->estado->estaTerminada()) {
            throw $this->error('Un trabajo terminado ya no se mueve.');
        }

        if ($maquina === null) {
            if ($trabajo->estado !== EstadoDeProgramacion::Pendiente) {
                throw $this->error('Un trabajo que ya empezó no vuelve a la bandeja. Movelo a otro día.');
            }

            if ($trabajo->maquina_id === null && $trabajo->fecha === null) {
                return new ProgramadorResultado(0);
            }

            $this->guardar($trabajo, null, null, $actor);

            return new ProgramadorResultado(1);
        }

        $this->exigirProgramable($trabajo->pedido);

        if (! $maquina->activa) {
            throw $this->error("La máquina {$maquina->nombre} está en mantenimiento: no se le programan trabajos. Elegí otra máquina.");
        }

        $cambiaElDia = $trabajo->fecha === null || $trabajo->fecha->toDateString() !== $fecha->toDateString();

        if ($cambiaElDia) {
            $this->exigirDiaValido($fecha, CalendarioHorario::de($taller), CalendarioSemana::hoyDe($taller));
        } elseif ($trabajo->maquina_id === $maquina->getKey()) {
            return new ProgramadorResultado(0);
        }

        $this->guardar($trabajo, $maquina, $fecha, $actor);

        $carga = $this->cargas->deLaSemana($taller, $semana);

        return new ProgramadorResultado(1, [...$this->avisosDelDia($carga, $fecha), ...$this->avisosDeLaMaquina($carga, $maquina)]);
    }

    /**
     * Escribe el destino y deja la fila de bitácora que corresponde.
     */
    private function guardar(Programacion $trabajo, ?Maquina $maquina, ?CarbonImmutable $fecha, Usuario $actor, bool $automatico = false): void
    {
        $habiaAgenda = $trabajo->estaAsignada();
        $antes = ['maquina' => $trabajo->maquina_id, 'fecha' => $trabajo->fecha?->toDateString()];

        $trabajo->fill(['maquina_id' => $maquina?->getKey(), 'fecha' => $fecha?->toDateString()])->save();

        $numero = $trabajo->pedido->etiquetaNumero();
        $despues = ['maquina' => $maquina?->uuid, 'fecha' => $fecha?->toDateString(), 'automatico' => $automatico];

        [$evento, $descripcion] = match (true) {
            $maquina === null => ['produccion.desasignada', "Sacó {$numero} de la agenda"],
            ! $habiaAgenda => ['produccion.asignada', "Asignó {$numero} a {$maquina->nombre} el ".mb_strtolower(CalendarioSemana::nombreLargo($fecha))],
            default => ['produccion.movida', "Movió {$numero} a {$maquina->nombre} el ".mb_strtolower(CalendarioSemana::nombreLargo($fecha))],
        };

        $this->registrar($trabajo, $evento, $descripcion, ['de' => $antes, 'a' => $despues], $actor);

        // Programar un pedido aprobado es mandarlo a producción (flujo B del contexto).
        if ($maquina !== null) {
            $this->flujo->entrarAProduccionAlProgramar($trabajo->pedido, $actor);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function registrar(Programacion $trabajo, string $evento, string $descripcion, array $datos, Usuario $actor, ?Pedido $pedido = null): void
    {
        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            $evento,
            $descripcion,
            null,
            $trabajo,
            [...$datos, 'pedido' => ($pedido ?? $trabajo->pedido)->uuid],
            $actor,
            $trabajo->taller_id,
        );
    }

    /**
     * Pasa el pedido a «Listo» cuando ya no le queda ninguna tarea sin terminar.
     */
    private function cerrarPedidoSiTermino(Pedido $pedido, Usuario $actor): void
    {
        if ($pedido->estado !== EstadoPedido::EnProduccion) {
            return;
        }

        $pendientes = Programacion::query()
            ->where('pedido_id', $pedido->getKey())
            ->where('estado', '!=', EstadoDeProgramacion::Terminada->value)
            ->exists();

        if (! $pendientes) {
            $this->flujo->mover($pedido, EstadoPedido::Listo, $actor);
        }
    }

    /**
     * El trabajo, con su pedido, leído con bloqueo y siempre dentro del taller.
     */
    private function bloquear(Taller $taller, string $uuid): Programacion
    {
        $fila = Str::isUuid($uuid)
            ? Programacion::query()->where('taller_id', $taller->getKey())->where('uuid', $uuid)->lockForUpdate()->first()
            : null;

        if ($fila === null) {
            throw $this->error('Ese trabajo ya no existe. Actualizá la pantalla.');
        }

        $fila->load('pedido');

        // Un pedido eliminado deja huérfano al trabajo: ya no se agenda.
        if ($fila->pedido === null) {
            throw $this->error('Ese trabajo ya no existe. Actualizá la pantalla.');
        }

        return $fila;
    }

    private function exigirProgramable(Pedido $pedido): void
    {
        if (! in_array($pedido->estado, Programacion::PEDIDOS_PROGRAMABLES, true)) {
            throw $this->error("Solo se programan pedidos aprobados o en producción, y {$pedido->etiquetaNumero()} está «".mb_strtolower($pedido->estado->etiqueta()).'».');
        }
    }

    private function exigirIniciable(Programacion $trabajo, Pedido $pedido): void
    {
        if ($pedido->estado !== EstadoPedido::EnProduccion) {
            throw $this->error("{$pedido->etiquetaNumero()} todavía no está en producción: mandalo a producción desde Pedidos antes de iniciar su trabajo.");
        }

        if (! $trabajo->estaAsignada()) {
            throw $this->error('Este trabajo todavía no tiene día ni máquina: pedile a quien programa que lo agende.');
        }

        $maquina = Maquina::query()->where('taller_id', $trabajo->taller_id)->whereKey($trabajo->maquina_id)->first();

        if ($maquina === null || ! $maquina->activa) {
            throw $this->error('La máquina de este trabajo está en mantenimiento: pedile a quien programa que lo mueva.');
        }
    }

    private function exigirDiaValido(CarbonImmutable $fecha, CalendarioHorario $horario, CarbonImmutable $hoy): void
    {
        if (! $horario->estaAbierto($fecha)) {
            throw $this->error('El taller está cerrado el '.mb_strtolower(CalendarioSemana::nombreLargo($fecha)).': elegí un día con turno.');
        }

        if ($fecha->lessThan($hoy)) {
            throw $this->error('El '.mb_strtolower(CalendarioSemana::nombreLargo($fecha)).' ya pasó: programá desde hoy en adelante.');
        }
    }

    /**
     * La técnica que hereda el pedido de su primer producto con una (el pedido debe traer `items.servicio.categoria`).
     */
    private static function tecnicaDe(Pedido $pedido): ?int
    {
        foreach ($pedido->items as $item) {
            $tecnica = $item->servicio?->categoria?->tecnica_id;

            if ($tecnica !== null) {
                return $tecnica;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function avisosDelDia(CargaDeLaSemana $carga, CarbonImmutable $dia): array
    {
        if (! $carga->semana->contiene($dia) || CargaNivel::de($carga->horasDelDia($dia), $carga->capacidadDelDia($dia)) !== CargaNivel::Saturado) {
            return [];
        }

        return ['El '.mb_strtolower(CalendarioSemana::nombreLargo($dia)).' quedó saturado: '.$carga->horasDelDia($dia).' de '.$carga->capacidadDelDia($dia).' h programadas.'];
    }

    /**
     * @return list<string>
     */
    private function avisosDeLaMaquina(CargaDeLaSemana $carga, Maquina $maquina): array
    {
        $capacidad = CargaDeLaSemana::capacidadDeMaquina($maquina);

        if (CargaNivel::de($carga->horasDeMaquina($maquina), $capacidad) !== CargaNivel::Saturado) {
            return [];
        }

        return ["{$maquina->nombre} pasó su capacidad de la semana: ".$carga->horasDeMaquina($maquina)." de {$capacidad} h."];
    }

    private function error(string $mensaje): ValidationException
    {
        return ValidationException::withMessages([self::CLAVE_DE_ERROR => $mensaje]);
    }
}
