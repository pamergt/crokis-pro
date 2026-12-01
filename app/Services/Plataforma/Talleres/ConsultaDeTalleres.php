<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoTaller;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Eloquent\Builder;

/**
 * La lista de talleres de la plataforma: búsqueda, estado y orden, con los
 * datos de cada fila en un puñado de consultas sin importar cuántos haya.
 */
final class ConsultaDeTalleres
{
    public const ESTADO_TODOS = 'todos';

    public const ORDEN_PREDETERMINADO = 'actividad';

    /** Clave del orden → etiqueta del selector. */
    public const ORDENES = [
        'actividad' => 'Última actividad',
        'alta' => 'Alta más reciente',
        'usuarios' => 'Más usuarios',
        'nombre' => 'Nombre A–Z',
    ];

    private const LARGO_BUSQUEDA = 80;

    /**
     * Cuántos talleres hay en total y por estado, sin filtros.
     *
     * @return array{todos: int, activo: int, pendiente: int, suspendido: int}
     */
    public function conteos(): array
    {
        $porEstado = Taller::query()->toBase()
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        return [
            self::ESTADO_TODOS => (int) $porEstado->sum(),
            EstadoTaller::Activo->value => (int) ($porEstado[EstadoTaller::Activo->value] ?? 0),
            EstadoTaller::Pendiente->value => (int) ($porEstado[EstadoTaller::Pendiente->value] ?? 0),
            EstadoTaller::Suspendido->value => (int) ($porEstado[EstadoTaller::Suspendido->value] ?? 0),
        ];
    }

    public function listar(string $busqueda, string $estado, string $orden, int $limite): ListadoDeTalleres
    {
        $talleres = $this->coincidentes($busqueda, $estado)
            ->withCount('membresias')
            ->with('suscripcionVigente.plan');

        $this->ordenar($talleres, $orden);

        // Se pide uno de más para saber si quedan otros sin traerlos.
        $encontrados = $talleres->limit($limite + 1)->get();

        return new ListadoDeTalleres(
            $encontrados->take($limite)->map(static fn (Taller $taller): FilaDeTaller => new FilaDeTaller(
                uuid: $taller->uuid,
                nombre: $taller->nombre,
                ubicacion: FormatoDeTaller::ubicacion($taller->departamento, $taller->municipio_zona),
                iniciales: $taller->iniciales(),
                usuarios: (int) $taller->membresias_count,
                plan: FormatoDeTaller::plan($taller->suscripcionVigente),
                estado: $taller->estado,
                alta: FormatoDeTaller::fecha($taller->created_at),
                actividad: FormatoDeTaller::actividad($taller->ultima_actividad_at),
                enRiesgo: FormatoDeTaller::enRiesgo($taller->estado, $taller->ultima_actividad_at),
            ))->values()->all(),
            hayMas: $encontrados->count() > $limite,
        );
    }

    /**
     * Talleres cuyo nombre, ubicación, NIT, correo o dueño coinciden con el
     * texto, y que están en el estado pedido.
     *
     * @return Builder<Taller>
     */
    public function coincidentes(string $busqueda, string $estado = self::ESTADO_TODOS): Builder
    {
        $texto = mb_substr(trim($busqueda), 0, self::LARGO_BUSQUEDA);

        return Taller::query()
            ->when(
                EstadoTaller::tryFrom($estado) !== null,
                static fn (Builder $consulta) => $consulta->where('estado', $estado),
            )
            ->when($texto !== '', static function (Builder $consulta) use ($texto): void {
                $patron = '%'.addcslashes($texto, '\\%_').'%';

                $consulta->where(static function (Builder $coincide) use ($patron): void {
                    $coincide->where('nombre', 'ilike', $patron)
                        ->orWhere('departamento', 'ilike', $patron)
                        ->orWhere('municipio_zona', 'ilike', $patron)
                        ->orWhere('nit', 'ilike', $patron)
                        ->orWhere('correo', 'ilike', $patron)
                        ->orWhereHas('membresias', static fn (Builder $membresia) => $membresia
                            ->where('es_principal', true)
                            ->whereHas('usuario', static fn (Builder $usuario) => $usuario->where('correo', 'ilike', $patron)));
                });
            });
    }

    /**
     * @param  Builder<Taller>  $consulta
     */
    private function ordenar(Builder $consulta, string $orden): void
    {
        match ($orden) {
            'alta' => $consulta->orderByDesc('created_at'),
            'usuarios' => $consulta->orderByDesc('membresias_count')->orderByDesc('created_at'),
            // Sin tildes ni eñes: la base no trae una collation en español.
            'nombre' => $consulta->orderByRaw("translate(lower(nombre), 'áéíóúüñ', 'aeiouun')"),
            default => $consulta->orderByRaw('ultima_actividad_at desc nulls last')->orderByDesc('created_at'),
        };

        $consulta->orderByDesc('id');
    }
}
