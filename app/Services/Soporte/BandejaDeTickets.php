<?php

namespace App\Services\Soporte;

use App\Enums\EstadoDeTicket;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Lo que la bandeja de soporte del panel lee: los números de arriba, el conteo
 * por estado y la lista de tickets de todos los talleres. Solo consulta; quien
 * llama ya comprobó `admin.soporte.ver` y trabaja en ámbito de plataforma.
 */
final class BandejaDeTickets
{
    /** Cuántos tickets se muestran de una vez; «Ver más tickets» agrega otro tanto. */
    public const POR_PAGINA = 25;

    public const LARGO_BUSQUEDA = 80;

    /** Filtro de estado que no filtra. */
    public const TODOS = 'todos';

    public const ASIGNACION_MIOS = 'mios';

    public const ASIGNACION_SIN_ASIGNAR = 'sin';

    /** Horas desde las que un ticket sin resolver cuenta como «viejo». */
    private const HORAS_VIEJO = 24;

    /** Días que cubre el número de resueltos. */
    private const DIAS_RESUELTOS = 7;

    /**
     * Un solo recorrido de la tabla para los números de la bandeja.
     *
     * @return array{total: int, abiertos: int, enProgreso: int, resueltos: int, resueltosRecientes: int, sinAsignar: int, masDe24Horas: int}
     */
    public function resumen(): array
    {
        $resuelto = EstadoDeTicket::Resuelto->value;

        $fila = Ticket::query()->toBase()
            ->selectRaw(
                <<<'SQL'
                count(*) as total,
                count(*) filter (where estado = ?) as abiertos,
                count(*) filter (where estado = ?) as en_progreso,
                count(*) filter (where estado = ?) as resueltos,
                count(*) filter (where estado = ? and resuelto_at >= ?) as resueltos_recientes,
                count(*) filter (where estado <> ? and asignado_a_id is null) as sin_asignar,
                count(*) filter (where estado <> ? and created_at <= ?) as mas_de_24_horas
                SQL,
                [
                    EstadoDeTicket::Abierto->value,
                    EstadoDeTicket::EnProgreso->value,
                    $resuelto,
                    $resuelto, now()->subDays(self::DIAS_RESUELTOS),
                    $resuelto,
                    $resuelto, now()->subHours(self::HORAS_VIEJO),
                ],
            )
            ->first();

        return [
            'total' => (int) $fila->total,
            'abiertos' => (int) $fila->abiertos,
            'enProgreso' => (int) $fila->en_progreso,
            'resueltos' => (int) $fila->resueltos,
            'resueltosRecientes' => (int) $fila->resueltos_recientes,
            'sinAsignar' => (int) $fila->sin_asignar,
            'masDe24Horas' => (int) $fila->mas_de_24_horas,
        ];
    }

    /**
     * Los tickets más nuevos primero, con lo que la fila necesita ya cargado.
     *
     * @param  string  $estado  TODOS o el valor de un {@see EstadoDeTicket}
     * @param  string  $asignacion  TODOS, ASIGNACION_MIOS, ASIGNACION_SIN_ASIGNAR o el uuid de quien los atiende
     * @return array{tickets: Collection<int, Ticket>, hayMas: bool}
     */
    public function listar(Usuario $agente, string $estado, string $asignacion, string $busqueda, int $limite): array
    {
        $texto = mb_substr(trim($busqueda), 0, self::LARGO_BUSQUEDA);
        $enEstado = EstadoDeTicket::tryFrom($estado);

        $tickets = Ticket::query()
            ->with(['taller' => fn ($taller) => $taller->withTrashed(), 'autor', 'asignadoA', 'ultimoMensaje.autor'])
            ->when($enEstado !== null, fn (Builder $consulta) => $consulta->where('estado', $enEstado))
            ->when($asignacion !== self::TODOS, fn (Builder $consulta) => $this->deAsignacion($consulta, $agente, $asignacion))
            ->when($texto !== '', fn (Builder $consulta) => $consulta->queCoinciden($texto))
            ->recientes()
            ->limit($limite + 1)
            ->get();

        return ['tickets' => $tickets->take($limite), 'hayMas' => $tickets->count() > $limite];
    }

    /**
     * @param  Builder<Ticket>  $consulta
     * @return Builder<Ticket>
     */
    private function deAsignacion(Builder $consulta, Usuario $agente, string $asignacion): Builder
    {
        return match ($asignacion) {
            self::ASIGNACION_MIOS => $consulta->where('asignado_a_id', $agente->getKey()),
            self::ASIGNACION_SIN_ASIGNAR => $consulta->sinAsignar(),
            default => Str::isUuid($asignacion)
                ? $consulta->whereHas('asignadoA', fn (Builder $persona) => $persona->where('uuid', $asignacion))
                : $consulta->whereRaw('false'),
        };
    }
}
