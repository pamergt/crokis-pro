<?php

namespace App\Services\Produccion;

use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Altas, cambios y bajas de las máquinas del taller y el ajuste de su
 * capacidad declarada.
 *
 * Quien llama ya comprobó el permiso `maquinas.gestionar` y validó la forma
 * de los datos; acá se aplican las reglas de negocio (cupo del plan, qué
 * estados se pueden cambiar, qué máquinas se pueden dar de baja), cada
 * cambio va en una transacción y deja su rastro en la bitácora.
 *
 * @phpstan-type DatosDeMaquina array{
 *     tecnica: string,
 *     tipo: string,
 *     cantidad: int,
 *     piezas_por_hora: int,
 *     horas_por_semana: int,
 *     especificaciones: list<array{0: string, 1: string}>,
 *     activa: bool,
 *     nota_mantenimiento: string|null,
 * }
 */
final class GestionDeMaquinas
{
    private const MAXIMO_DECLARADO = 1_000_000;

    /** Cómo se llama cada dato en el detalle de la bitácora. */
    private const ETIQUETAS = [
        'tecnica_id' => 'técnica',
        'tipo' => 'tipo',
        'nombre' => 'nombre',
        'nombre_corto' => 'nombre corto',
        'cantidad' => 'unidades',
        'piezas_por_hora' => 'piezas por hora',
        'horas_por_semana' => 'horas por semana',
        'especificaciones' => 'especificaciones',
        'activa' => 'estado',
        'mantenimiento_desde' => 'mantenimiento desde',
        'nota_mantenimiento' => 'nota de mantenimiento',
    ];

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly CapacidadDeMaquinas $capacidad,
    ) {}

    /**
     * @param  DatosDeMaquina  $datos  `tipo` es el de la lista o el nombre libre de «Otra».
     *
     * @throws ValidationException Si el plan no admite más máquinas.
     */
    public function crear(Taller $taller, array $datos, Usuario $actor): Maquina
    {
        return DB::transaction(function () use ($taller, $datos, $actor): Maquina {
            $tecnica = $this->tecnica($datos['tecnica']);

            $this->exigirCupo($taller, $datos['cantidad']);

            $nombre = $this->nombreDisponible($taller, $datos['tipo']);

            $maquina = Maquina::query()->create([
                'taller_id' => $taller->getKey(),
                'tecnica_id' => $tecnica->getKey(),
                'nombre' => $nombre,
                'nombre_corto' => self::nombreCorto($nombre),
                'tipo' => $datos['tipo'],
                'cantidad' => $datos['cantidad'],
                'activa' => $datos['activa'],
                'piezas_por_hora' => $datos['piezas_por_hora'],
                'horas_por_semana' => $datos['horas_por_semana'],
                'especificaciones' => $datos['especificaciones'],
                ...$this->datosDeMantenimiento($taller, $datos['activa'], $datos['nota_mantenimiento']),
            ]);

            $this->asegurarCapacidad($taller, $tecnica);

            $this->registrar($taller, $actor, $maquina, 'maquina.creada', "Agregó la máquina «{$maquina->nombre}»", $tecnica->nombre);

            return $maquina;
        });
    }

    /**
     * @param  DatosDeMaquina  $datos
     *
     * @throws ValidationException Si el plan no admite las unidades que se suman.
     */
    public function actualizar(Maquina $maquina, array $datos, Usuario $actor): Maquina
    {
        return DB::transaction(function () use ($maquina, $datos, $actor): Maquina {
            $taller = $this->tallerDe($maquina);
            $tecnica = $this->tecnica($datos['tecnica']);
            $estabaActiva = $maquina->activa;

            if ($datos['cantidad'] > $maquina->cantidad) {
                $this->exigirCupo($taller, $datos['cantidad'] - $maquina->cantidad);
            }

            // El nombre se conserva mientras no cambie qué máquina es.
            if ($maquina->tecnica_id !== $tecnica->getKey() || $maquina->tipo !== $datos['tipo']) {
                $nombre = $this->nombreDisponible($taller, $datos['tipo'], $maquina->getKey());
                $maquina->nombre = $nombre;
                $maquina->nombre_corto = self::nombreCorto($nombre);
            }

            $maquina->fill([
                'tecnica_id' => $tecnica->getKey(),
                'tipo' => $datos['tipo'],
                'cantidad' => $datos['cantidad'],
                'piezas_por_hora' => $datos['piezas_por_hora'],
                'horas_por_semana' => $datos['horas_por_semana'],
                'especificaciones' => $datos['especificaciones'],
            ]);

            if ($datos['activa'] !== $estabaActiva) {
                $maquina->fill($this->datosDeMantenimiento($taller, $datos['activa'], $datos['nota_mantenimiento']));
            } elseif (! $datos['activa']) {
                $maquina->nota_mantenimiento = self::textoONulo($datos['nota_mantenimiento']);
            }

            $maquina->activa = $datos['activa'];

            $cambios = array_map(
                static fn (string $columna): string => self::ETIQUETAS[$columna] ?? $columna,
                array_keys($maquina->getDirty()),
            );
            $maquina->save();

            $this->asegurarCapacidad($taller, $tecnica);

            if ($cambios !== []) {
                $this->registrar($taller, $actor, $maquina, 'maquina.editada', "Editó la máquina «{$maquina->nombre}»", 'Cambió: '.implode(', ', $cambios));
            }

            return $maquina;
        });
    }

    /**
     * Saca la máquina de la agenda: se queda con sus datos, pero Crokis no le programa trabajos.
     *
     * @throws ValidationException Si ya estaba en mantenimiento.
     */
    public function ponerEnMantenimiento(Maquina $maquina, ?string $nota, Usuario $actor): Maquina
    {
        if (! $maquina->activa) {
            throw ValidationException::withMessages(['maquina' => "«{$maquina->nombre}» ya está en mantenimiento."]);
        }

        return DB::transaction(function () use ($maquina, $nota, $actor): Maquina {
            $taller = $this->tallerDe($maquina);

            $maquina->fill(['activa' => false, ...$this->datosDeMantenimiento($taller, false, $nota)])->save();

            $this->registrar($taller, $actor, $maquina, 'maquina.mantenimiento', "Puso en mantenimiento «{$maquina->nombre}»", self::textoONulo($nota));

            return $maquina;
        });
    }

    /**
     * Devuelve la máquina a la agenda.
     *
     * @throws ValidationException Si ya estaba disponible.
     */
    public function reactivar(Maquina $maquina, Usuario $actor): Maquina
    {
        if ($maquina->activa) {
            throw ValidationException::withMessages(['maquina' => "«{$maquina->nombre}» ya está disponible para programar."]);
        }

        return DB::transaction(function () use ($maquina, $actor): Maquina {
            $taller = $this->tallerDe($maquina);

            $maquina->fill(['activa' => true, ...$this->datosDeMantenimiento($taller, true, null)])->save();

            $this->registrar($taller, $actor, $maquina, 'maquina.reactivada', "Devolvió a la agenda «{$maquina->nombre}»");

            return $maquina;
        });
    }

    /**
     * Borrado lógico: el historial de producción sigue apuntando a la máquina.
     *
     * @throws ValidationException Si todavía tiene trabajos programados.
     */
    public function eliminar(Maquina $maquina, Usuario $actor): void
    {
        $pendientes = $this->programacionesFuturas($maquina);

        if ($pendientes > 0) {
            $trabajos = $pendientes === 1 ? '1 trabajo programado' : "{$pendientes} trabajos programados";

            throw ValidationException::withMessages([
                'maquina' => "No se puede eliminar «{$maquina->nombre}»: tiene {$trabajos} desde hoy. Reprogramalo en Producción o ponela en mantenimiento.",
            ]);
        }

        DB::transaction(function () use ($maquina, $actor): void {
            $maquina->delete();

            $this->registrar($this->tallerDe($maquina), $actor, $maquina, 'maquina.eliminada', "Eliminó la máquina «{$maquina->nombre}»");
        });
    }

    /**
     * Trabajos de hoy en adelante que todavía no terminan y están en esta máquina.
     */
    public function programacionesFuturas(Maquina $maquina): int
    {
        $hoy = CarbonImmutable::now($this->tallerDe($maquina)->zona_horaria ?? config('app.timezone'));

        return Programacion::query()
            ->where('taller_id', $maquina->taller_id)
            ->where('maquina_id', $maquina->getKey())
            ->where('estado', '!=', 'terminada')
            ->whereDate('fecha', '>=', $hoy->toDateString())
            ->count();
    }

    /**
     * Sube o baja la capacidad declarada de una técnica de a 50 piezas por
     * semana, sin bajar de 50. Parte siempre del valor guardado.
     *
     * @param  int  $direccion  1 para subir, -1 para bajar.
     */
    public function ajustarCapacidad(Taller $taller, string $tecnicaClave, int $direccion, Usuario $actor): CapacidadTecnica
    {
        if (! in_array($direccion, [-1, 1], true)) {
            throw new InvalidArgumentException('La capacidad se ajusta de a un paso: 1 o -1.');
        }

        return DB::transaction(function () use ($taller, $tecnicaClave, $direccion, $actor): CapacidadTecnica {
            $tecnica = $this->tecnica($tecnicaClave);

            $capacidad = CapacidadTecnica::query()
                ->where('taller_id', $taller->getKey())
                ->where('tecnica_id', $tecnica->getKey())
                ->lockForUpdate()
                ->first();

            $anterior = $capacidad?->declarada_piezas_semana ?? $this->capacidad->declaradaInicial($taller, $tecnica->getKey());
            $nueva = min(self::MAXIMO_DECLARADO, max(CapacidadDeMaquinas::MINIMO_DECLARADO, $anterior + $direccion * CapacidadDeMaquinas::PASO_DE_AJUSTE));

            $capacidad ??= new CapacidadTecnica(['taller_id' => $taller->getKey(), 'tecnica_id' => $tecnica->getKey()]);
            $capacidad->declarada_piezas_semana = $nueva;

            if ($capacidad->isDirty()) {
                $capacidad->save();

                $this->bitacora->registrar(
                    Bitacora::CATEGORIA_TALLER,
                    'capacidad.ajustada',
                    "Ajustó la capacidad declarada de {$tecnica->nombre} a ".number_format($nueva).' piezas por semana',
                    'Antes: '.number_format($anterior).' piezas por semana',
                    sujeto: $capacidad,
                    datos: ['tecnica' => $tecnica->clave, 'antes' => $anterior, 'despues' => $nueva],
                    actor: $actor,
                    tallerId: $taller->getKey(),
                );
            }

            return $capacidad;
        });
    }

    /**
     * Nombre con el que se guarda una máquina: el tipo y, si ya hay otra con
     * ese nombre, un número («Pulpo manual 2»).
     */
    private function nombreDisponible(Taller $taller, string $tipo, ?int $excepto = null): string
    {
        $base = Str::limit(trim($tipo), 110, '');
        $existentes = Maquina::query()
            ->where('taller_id', $taller->getKey())
            ->when($excepto !== null, static fn ($consulta) => $consulta->whereKeyNot($excepto))
            ->pluck('nombre')
            ->map(static fn (string $nombre): string => mb_strtolower($nombre))
            ->all();

        $nombre = $base;

        for ($numero = 2; in_array(mb_strtolower($nombre), $existentes, true); $numero++) {
            $nombre = "{$base} {$numero}";
        }

        return $nombre;
    }

    /**
     * Toda técnica con máquinas tiene su capacidad declarada: si todavía no
     * la tiene, arranca con lo que suman sus máquinas.
     */
    private function asegurarCapacidad(Taller $taller, Tecnica $tecnica): void
    {
        $existe = CapacidadTecnica::query()
            ->where('taller_id', $taller->getKey())
            ->where('tecnica_id', $tecnica->getKey())
            ->exists();

        if (! $existe) {
            CapacidadTecnica::query()->create([
                'taller_id' => $taller->getKey(),
                'tecnica_id' => $tecnica->getKey(),
                'declarada_piezas_semana' => $this->capacidad->declaradaInicial($taller, $tecnica->getKey()),
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function exigirCupo(Taller $taller, int $unidadesNuevas): void
    {
        // Con el taller bloqueado, dos altas a la vez no se pasan del límite del plan.
        Taller::query()->whereKey($taller->getKey())->lockForUpdate()->value('id');

        $limite = $taller->suscripcionVigente()->with('plan')->first()?->plan?->limite_maquinas;

        if ($limite === null) {
            return;
        }

        $unidades = (int) Maquina::query()->where('taller_id', $taller->getKey())->sum('cantidad');

        if ($unidades + $unidadesNuevas > $limite) {
            throw ValidationException::withMessages([
                'cantidad' => "Tu plan permite hasta {$limite} máquinas. Mejorá tu plan para agregar más.",
            ]);
        }
    }

    /**
     * Desde cuándo y por qué está en mantenimiento (o nada, si está disponible).
     *
     * @return array{mantenimiento_desde: string|null, nota_mantenimiento: string|null}
     */
    private function datosDeMantenimiento(Taller $taller, bool $activa, ?string $nota): array
    {
        if ($activa) {
            return ['mantenimiento_desde' => null, 'nota_mantenimiento' => null];
        }

        return [
            'mantenimiento_desde' => CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'))->toDateString(),
            'nota_mantenimiento' => self::textoONulo($nota),
        ];
    }

    private function tecnica(string $clave): Tecnica
    {
        if (! in_array($clave, TiposDeMaquina::tecnicas(), true)) {
            throw new InvalidArgumentException("La técnica «{$clave}» no admite máquinas.");
        }

        return Tecnica::query()->where('clave', $clave)->firstOrFail();
    }

    private function tallerDe(Maquina $maquina): Taller
    {
        return Taller::query()->findOrFail($maquina->taller_id);
    }

    private function registrar(Taller $taller, Usuario $actor, Maquina $maquina, string $evento, string $descripcion, ?string $detalle = null): void
    {
        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            $evento,
            $descripcion,
            $detalle,
            sujeto: $maquina,
            actor: $actor,
            tallerId: $taller->getKey(),
        );
    }

    private static function nombreCorto(string $nombre): string
    {
        return Str::limit($nombre, 39, '…');
    }

    private static function textoONulo(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' ? null : $texto;
    }
}
