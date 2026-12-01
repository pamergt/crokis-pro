<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\EstadoDeTicket;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Enums\TipoDeNovedad;
use App\Enums\TonoDelPanel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo último que pasó en la plataforma, para «Actividad reciente»: talleres
 * que se crearon, cuentas que se activaron o crecieron o se enfriaron, y
 * tickets que llegaron o se cerraron. Se arma con lo que hay en las tablas de
 * cada cosa, no con la bitácora: ahí solo quedan las acciones sensibles.
 */
final class ActividadReciente
{
    /** Novedades que se muestran por filtro. */
    public const LIMITE = 8;

    /** Cuántos días atrás se mira lo que pasó. */
    public const DIAS_DE_HISTORIAL = 30;

    /** Un taller activo que no entra desde hace tanto se marca «En riesgo»… */
    private const DIAS_PARA_EN_RIESGO = CifrasDeTalleres::DIAS_CON_USO;

    /** …mientras no lleve más de esto sin entrar: pasado ese plazo se da por perdido. */
    private const DIAS_PARA_PERDIDO = 90;

    private const LARGO_DEL_ASUNTO = 90;

    public function consultar(CarbonImmutable $ahora): ActividadDelPanel
    {
        $desde = $ahora->subDays(self::DIAS_DE_HISTORIAL);

        $talleres = $this->talleresCreados($desde, $ahora);
        $cuentas = $this->recientes([
            ...$this->cuentasActivadas($desde, $ahora),
            ...$this->usuariosAgregados($desde, $ahora),
            ...$this->cuentasEnRiesgo($ahora),
        ]);
        $tickets = $this->tickets($desde, $ahora);

        return new ActividadDelPanel(
            todo: $this->recientes([...$talleres, ...$cuentas, ...$tickets]),
            porTipo: [
                TipoDeNovedad::Taller->value => $talleres,
                TipoDeNovedad::Cuenta->value => $cuentas,
                TipoDeNovedad::Ticket->value => $tickets,
            ],
        );
    }

    /**
     * @return list<NovedadDelPanel>
     */
    private function talleresCreados(CarbonImmutable $desde, CarbonImmutable $ahora): array
    {
        return DB::table('plataforma.talleres as t')
            ->leftJoin('seguridad.usuarios as u', 'u.id', '=', 't.creado_por_id')
            ->whereNull('t.deleted_at')
            ->where('t.created_at', '>=', $desde)
            ->orderByDesc('t.created_at')
            ->limit(self::LIMITE)
            ->get(['t.nombre', 't.estado', 't.created_at', 'u.nombre as creador'])
            ->map(function (object $taller) use ($ahora): NovedadDelPanel {
                $momento = FormatoDelPanel::instante($taller->created_at);
                $pendiente = $taller->estado === EstadoTaller::Pendiente->value;

                return new NovedadDelPanel(
                    tipo: TipoDeNovedad::Taller,
                    momento: $momento,
                    texto: "Se creó el taller {$taller->nombre}",
                    detalle: self::detalle($momento, $ahora, $taller->creador === null ? null : "por {$taller->creador}"),
                    chip: $pendiente ? 'Invitado' : null,
                    tonoDelChip: TonoDelPanel::Ambar,
                );
            })->all();
    }

    /**
     * Talleres cuyo dueño terminó el asistente de alta (activó su cuenta y configuró el taller).
     *
     * @return list<NovedadDelPanel>
     */
    private function cuentasActivadas(CarbonImmutable $desde, CarbonImmutable $ahora): array
    {
        return DB::table('plataforma.talleres as t')
            ->leftJoin('seguridad.membresias as m', function ($union): void {
                $union->on('m.taller_id', '=', 't.id')
                    ->where('m.es_principal', true)
                    ->where('m.estado', EstadoMembresia::Activo->value);
            })
            ->leftJoin('seguridad.usuarios as u', 'u.id', '=', 'm.usuario_id')
            ->whereNull('t.deleted_at')
            ->where('t.onboarding_completado_at', '>=', $desde)
            ->orderByDesc('t.onboarding_completado_at')
            ->limit(self::LIMITE)
            ->get(['t.id', 't.nombre', 't.onboarding_completado_at as momento', 'u.nombre as dueno'])
            ->unique('id')
            ->map(function (object $taller) use ($ahora): NovedadDelPanel {
                $momento = FormatoDelPanel::instante($taller->momento);

                return new NovedadDelPanel(
                    tipo: TipoDeNovedad::Cuenta,
                    momento: $momento,
                    texto: "{$taller->nombre} activó su cuenta y completó el onboarding",
                    detalle: self::detalle($momento, $ahora, $taller->dueno === null ? null : "dueño: {$taller->dueno}"),
                );
            })->values()->all();
    }

    /**
     * Personas que se sumaron a un taller (sin contar a su dueño), juntas por taller y por día.
     *
     * @return list<NovedadDelPanel>
     */
    private function usuariosAgregados(CarbonImmutable $desde, CarbonImmutable $ahora): array
    {
        return DB::table('seguridad.membresias as m')
            ->join('plataforma.talleres as t', 't.id', '=', 'm.taller_id')
            ->whereNull('t.deleted_at')
            ->where('m.es_principal', false)
            ->where('m.estado', EstadoMembresia::Activo->value)
            ->where('m.aceptada_at', '>=', $desde)
            ->groupBy('t.id', 't.nombre')
            ->groupByRaw('(m.aceptada_at at time zone ?)::date', [(string) config('app.timezone')])
            ->selectRaw('t.nombre, count(*) as total, max(m.aceptada_at) as momento')
            ->orderByDesc('momento')
            ->limit(self::LIMITE)
            ->get()
            ->map(function (object $grupo) use ($ahora): NovedadDelPanel {
                $momento = FormatoDelPanel::instante($grupo->momento);
                $personas = FormatoDelPanel::cantidad((int) $grupo->total, 'usuario', 'usuarios');

                return new NovedadDelPanel(
                    tipo: TipoDeNovedad::Cuenta,
                    momento: $momento,
                    texto: "{$grupo->nombre} agregó {$personas} a su taller",
                    detalle: FormatoDelPanel::momento($momento, $ahora),
                );
            })->all();
    }

    /**
     * Talleres activos que dejaron de entrar. La novedad se fecha el día en
     * que cruzaron el plazo, que es cuando se volvió una alerta.
     *
     * @return list<NovedadDelPanel>
     */
    private function cuentasEnRiesgo(CarbonImmutable $ahora): array
    {
        $referencia = 'coalesce(ultima_actividad_at, created_at)';

        return DB::table('plataforma.talleres')
            ->whereNull('deleted_at')
            ->where('estado', EstadoTaller::Activo->value)
            ->whereRaw("{$referencia} < ?", [$ahora->subDays(self::DIAS_PARA_EN_RIESGO)])
            ->whereRaw("{$referencia} >= ?", [$ahora->subDays(self::DIAS_PARA_PERDIDO)])
            ->selectRaw("nombre, {$referencia} as ultimo_ingreso")
            ->orderByDesc('ultimo_ingreso')
            ->limit(self::LIMITE)
            ->get()
            ->map(function (object $taller) use ($ahora): NovedadDelPanel {
                $ultimo = FormatoDelPanel::instante($taller->ultimo_ingreso);
                $dias = max(0, (int) $ultimo->startOfDay()->diffInDays($ahora->startOfDay()));

                return new NovedadDelPanel(
                    tipo: TipoDeNovedad::Cuenta,
                    momento: $ultimo->addDays(self::DIAS_PARA_EN_RIESGO),
                    texto: "{$taller->nombre} no entra desde hace {$dias} días",
                    detalle: 'Último ingreso: '.$ultimo->day.' '.FormatoDelPanel::mesCorto($ultimo),
                    chip: 'En riesgo',
                    tonoDelChip: TonoDelPanel::Coral,
                );
            })->all();
    }

    /**
     * Tickets que llegaron o, si ya se resolvieron, que se cerraron.
     *
     * @return list<NovedadDelPanel>
     */
    private function tickets(CarbonImmutable $desde, CarbonImmutable $ahora): array
    {
        $resuelto = EstadoDeTicket::Resuelto->value;
        $momento = "case when k.estado = '{$resuelto}' and k.resuelto_at is not null then k.resuelto_at else k.created_at end";

        return DB::table('soporte.tickets as k')
            ->join('plataforma.talleres as t', 't.id', '=', 'k.taller_id')
            ->whereRaw("{$momento} >= ?", [$desde])
            ->selectRaw("k.numero, k.asunto, k.estado, t.nombre as taller, {$momento} as momento")
            ->orderByDesc('momento')
            ->limit(self::LIMITE)
            ->get()
            ->map(function (object $ticket) use ($ahora): NovedadDelPanel {
                $estado = EstadoDeTicket::from($ticket->estado);
                $instante = FormatoDelPanel::instante($ticket->momento);
                $asunto = Str::limit($ticket->asunto, self::LARGO_DEL_ASUNTO);

                [$texto, $chip, $tono] = match ($estado) {
                    EstadoDeTicket::Abierto => ["Ticket #{$ticket->numero}: \"{$asunto}\"", 'Abierto', TonoDelPanel::Coral],
                    EstadoDeTicket::EnProgreso => ["Ticket #{$ticket->numero}: \"{$asunto}\"", 'En proceso', TonoDelPanel::Ambar],
                    EstadoDeTicket::Resuelto => ["Ticket #{$ticket->numero} cerrado: {$asunto}", 'Cerrado', TonoDelPanel::Exito],
                };

                return new NovedadDelPanel(
                    tipo: TipoDeNovedad::Ticket,
                    momento: $instante,
                    texto: $texto,
                    detalle: self::detalle($instante, $ahora, $ticket->taller),
                    chip: $chip,
                    tonoDelChip: $tono,
                );
            })->all();
    }

    /**
     * Las más nuevas primero, hasta el límite del diseño.
     *
     * @param  list<NovedadDelPanel>  $novedades
     * @return list<NovedadDelPanel>
     */
    private function recientes(array $novedades): array
    {
        return Collection::make($novedades)
            ->sortByDesc(static fn (NovedadDelPanel $novedad): int => $novedad->momento->getTimestamp())
            ->take(self::LIMITE)
            ->values()
            ->all();
    }

    private static function detalle(CarbonImmutable $momento, CarbonImmutable $ahora, ?string $quien): string
    {
        $cuando = FormatoDelPanel::momento($momento, $ahora);

        return $quien === null ? $cuando : "{$cuando} · {$quien}";
    }
}
