<?php

namespace App\Services\Plataforma\Configuracion;

use App\Enums\TipoDeAuditoria;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Lee la bitácora (`auditoria.registros`) para Configuración → Auditoría: filtra
 * por tipo, busca, cuenta y arma lo que dibuja cada fila. La bitácora es de solo
 * inserción: acá nada se edita ni se borra.
 *
 * Cada filtro es un chip de la pantalla:
 *  - `plataforma` (el de entrada): los cinco tipos del diseño más `configuracion.*`,
 *    `soporte.*` y `plan.*`, que son la actividad de plataforma.
 *  - `taller`, `suspension`, `impersonar`, `plan`, `interno`: un tipo (ver `TipoDeAuditoria`).
 *  - `otros`: todo lo que no es de esos cinco tipos.
 *  - `todos`: toda la bitácora, también lo que pasa dentro de los talleres.
 */
final class ConsultaDeAuditoria
{
    public const FILTRO_PLATAFORMA = 'plataforma';

    public const FILTRO_TODOS = 'todos';

    public const POR_PAGINA = 25;

    /** Eventos que, sin ser de uno de los cinco tipos, también son de plataforma. */
    private const PREFIJOS_DE_PLATAFORMA = ['configuracion.', 'soporte.', 'plan.'];

    /** Largo máximo de lo que se busca. */
    private const LARGO_BUSQUEDA = 80;

    /**
     * Los filtros válidos, en el orden de los chips.
     *
     * @return list<string>
     */
    public static function filtros(): array
    {
        return [
            self::FILTRO_PLATAFORMA,
            ...array_map(static fn (TipoDeAuditoria $tipo): string => $tipo->value, TipoDeAuditoria::cases()),
            self::FILTRO_TODOS,
        ];
    }

    /**
     * Registros del filtro que coinciden con el texto (descripción, detalle o autor), del más nuevo al más viejo.
     *
     * @return Builder<RegistroAuditoria>
     */
    public function consulta(string $filtro, string $texto = ''): Builder
    {
        $texto = mb_substr(trim($texto), 0, self::LARGO_BUSQUEDA);

        return $this->deFiltro(RegistroAuditoria::query(), $filtro)
            ->when($texto !== '', function (Builder $consulta) use ($texto): void {
                $patron = '%'.addcslashes($texto, '\\%_').'%';

                $consulta->where(function (Builder $coincide) use ($patron): void {
                    $coincide->where('descripcion', 'ilike', $patron)
                        ->orWhere('detalle', 'ilike', $patron)
                        ->orWhere('actor_nombre', 'ilike', $patron);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Cuántos registros tiene cada chip, sin importar lo que se esté buscando.
     *
     * @return array<string, int> filtro → cantidad
     */
    public function conteos(): array
    {
        $conteos = array_fill_keys(self::filtros(), 0);

        $porEvento = RegistroAuditoria::query()->toBase()
            ->selectRaw('evento, count(*) as total')
            ->groupBy('evento')
            ->pluck('total', 'evento');

        foreach ($porEvento as $evento => $total) {
            $tipo = TipoDeAuditoria::desde($evento);

            $conteos[$tipo->value] += $total;
            $conteos[self::FILTRO_TODOS] += $total;

            if ($tipo !== TipoDeAuditoria::Otros || $this->esDePlataforma($evento)) {
                $conteos[self::FILTRO_PLATAFORMA] += $total;
            }
        }

        return $conteos;
    }

    /**
     * Lo que dibuja cada fila de la lista.
     *
     * @param  iterable<RegistroAuditoria>  $registros
     * @return list<array{tipo: TipoDeAuditoria, texto: string, detalle: string|null, autor: string, fecha: string}>
     */
    public function filas(iterable $registros): array
    {
        $registros = Collection::make($registros);
        $talleres = $this->nombresDeTalleres($registros);

        return $registros->map(fn (RegistroAuditoria $registro): array => [
            'tipo' => $tipo = TipoDeAuditoria::desde($registro->evento),
            'texto' => $registro->descripcion,
            'detalle' => $this->detalle($registro, $tipo, $talleres[$registro->taller_id] ?? null),
            'autor' => $registro->actor_nombre ?? 'Sistema',
            'fecha' => self::fecha($registro->created_at),
        ])->all();
    }

    /**
     * El taller al que pertenece cada registro, para cuando el texto no lo nombra.
     *
     * @param  Collection<int, RegistroAuditoria>  $registros
     * @return array<int, string> id de taller → nombre
     */
    private function nombresDeTalleres(Collection $registros): array
    {
        $ids = $registros->pluck('taller_id')->filter()->unique()->all();

        return $ids === [] ? [] : Taller::query()->withTrashed()->whereIn('id', $ids)->pluck('nombre', 'id')->all();
    }

    /**
     * «Hoy, 9:12 AM», «Ayer, 4:02 PM», «2 sep, 3:18 PM» y, de otro año, «2 sep 2025, 3:18 PM».
     */
    public static function fecha(Carbon $fecha): string
    {
        $hora = $fecha->format('g:i A');
        $dia = str_replace('.', '', $fecha->translatedFormat($fecha->year === now()->year ? 'j M' : 'j M Y'));

        return match (true) {
            $fecha->isToday() => "Hoy, {$hora}",
            $fecha->isYesterday() => "Ayer, {$hora}",
            default => "{$dia}, {$hora}",
        };
    }

    /**
     * Línea de abajo del texto: el detalle de la bitácora y, si el texto no lo nombra, el taller.
     * En «Entró como taller» sale el motivo y la duración de la sesión que guarda `datos`.
     */
    private function detalle(RegistroAuditoria $registro, TipoDeAuditoria $tipo, ?string $taller): ?string
    {
        $partes = [$registro->detalle];

        if ($tipo === TipoDeAuditoria::Impersonar) {
            $motivo = $registro->datos['motivo'] ?? null;
            $minutos = $registro->datos['minutos'] ?? null;

            $partes = [
                is_string($motivo) && $motivo !== '' ? "Motivo: {$motivo}" : $registro->detalle,
                is_int($minutos) ? ($registro->evento === 'impersonacion.iniciada' ? "hasta {$minutos} minutos de sesión" : "sesión de {$minutos} minutos") : null,
            ];
        }

        $texto = mb_strtolower($registro->descripcion.' '.implode(' ', array_filter($partes)));

        if ($taller !== null && ! str_contains($texto, mb_strtolower($taller))) {
            $partes[] = $taller;
        }

        return implode(' · ', array_filter($partes)) ?: null;
    }

    /**
     * @param  Builder<RegistroAuditoria>  $consulta
     * @return Builder<RegistroAuditoria>
     */
    private function deFiltro(Builder $consulta, string $filtro): Builder
    {
        $tipo = TipoDeAuditoria::tryFrom($filtro);

        return match (true) {
            $filtro === self::FILTRO_PLATAFORMA => $consulta->where(fn (Builder $de) => $this->deTipos($de, TipoDeAuditoria::conocidos(), self::PREFIJOS_DE_PLATAFORMA)),
            $tipo === TipoDeAuditoria::Otros => $consulta->whereNot(fn (Builder $de) => $this->deTipos($de, TipoDeAuditoria::conocidos())),
            $tipo !== null => $consulta->where(fn (Builder $de) => $this->deTipos($de, [$tipo])),
            default => $consulta,
        };
    }

    /**
     * Agrega a la condición los eventos de los tipos dados y los prefijos extra, unidos con «o».
     *
     * @param  Builder<RegistroAuditoria>  $consulta
     * @param  list<TipoDeAuditoria>  $tipos
     * @param  list<string>  $prefijosExtra
     */
    private function deTipos(Builder $consulta, array $tipos, array $prefijosExtra = []): void
    {
        $prefijos = $prefijosExtra;

        foreach ($tipos as $tipo) {
            $consulta->orWhereIn('evento', $tipo->eventos());
            $prefijos = [...$prefijos, ...$tipo->prefijos()];
        }

        foreach ($prefijos as $prefijo) {
            $consulta->orWhere('evento', 'like', addcslashes($prefijo, '\\%_').'%');
        }
    }

    private function esDePlataforma(string $evento): bool
    {
        foreach (self::PREFIJOS_DE_PLATAFORMA as $prefijo) {
            if (str_starts_with($evento, $prefijo)) {
                return true;
            }
        }

        return false;
    }
}
