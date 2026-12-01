<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Talleres creados por el equipo cuyo dueño no activó todavía su cuenta.
 * Los días se cuentan desde el último envío de la invitación (cada reenvío
 * reinicia la cuenta); si no hay registro del envío, desde que se creó el taller.
 */
final class InvitacionesPendientes
{
    /** Días a partir de los cuales la espera es larga: es lo que dura el enlace de la invitación. */
    public const DIAS_DE_ESPERA_LARGA = 7;

    /** Cuántos se listan en el dashboard. */
    public const LIMITE = 5;

    public function consultar(CarbonImmutable $ahora): ResumenDePendientes
    {
        // «Hace 7 días o más» en días de calendario: antes de las 00:00 de hace 6 días.
        $limiteDeEsperaLarga = $ahora->startOfDay()->subDays(self::DIAS_DE_ESPERA_LARGA - 1);

        $cifras = DB::query()->fromSub($this->pendientes(), 'p')
            ->selectRaw('count(*) as total, count(*) filter (where espera_desde < ?) as largas', [$limiteDeEsperaLarga])
            ->first();

        $total = (int) $cifras->total;

        if ($total === 0) {
            return new ResumenDePendientes(0, 0, []);
        }

        $filas = DB::query()->fromSub($this->pendientes(), 'p')
            ->orderBy('espera_desde')
            ->orderBy('nombre')
            ->limit(self::LIMITE)
            ->get();

        return new ResumenDePendientes(
            total: $total,
            conEsperaLarga: (int) $cifras->largas,
            lista: $filas->map(function (object $fila) use ($ahora): PendienteDeActivacion {
                $dias = $this->diasDeEspera(FormatoDelPanel::instante($fila->espera_desde), $ahora);

                return new PendienteDeActivacion(
                    uuid: $fila->uuid,
                    nombre: $fila->nombre,
                    iniciales: Usuario::inicialesDe($fila->nombre),
                    correo: (string) $fila->correo,
                    dias: $dias,
                    esperaLarga: $dias >= self::DIAS_DE_ESPERA_LARGA,
                );
            })->all(),
        );
    }

    /**
     * Cada taller pendiente con el correo de su dueño y desde cuándo espera.
     */
    private function pendientes(): Builder
    {
        $ultimoEnvio = DB::table('seguridad.invitaciones as i')
            ->selectRaw('max(i.ultimo_envio_at)')
            ->whereColumn('i.taller_id', 't.id')
            ->whereColumn('i.usuario_id', 'm.usuario_id')
            ->whereNull('i.aceptada_at');

        return DB::table((new Taller)->getTable().' as t')
            ->leftJoin('seguridad.membresias as m', function ($union): void {
                $union->on('m.taller_id', '=', 't.id')
                    ->where('m.es_principal', true)
                    ->where('m.estado', EstadoMembresia::Pendiente->value);
            })
            ->leftJoin('seguridad.usuarios as u', 'u.id', '=', 'm.usuario_id')
            ->whereNull('t.deleted_at')
            ->where('t.estado', EstadoTaller::Pendiente->value)
            ->selectRaw(
                'distinct on (t.id) t.uuid, t.nombre, coalesce(u.correo, t.correo) as correo,
                 coalesce(('.$ultimoEnvio->toSql().'), t.created_at) as espera_desde',
            );
    }

    private function diasDeEspera(CarbonImmutable $desde, CarbonImmutable $ahora): int
    {
        return max(0, (int) $desde->startOfDay()->diffInDays($ahora->startOfDay()));
    }
}
