<?php

namespace App\Services\Taller\Onboarding;

use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Services\Produccion\Capacidad\CapacidadDeTecnica;
use App\Services\Produccion\CapacidadDeMaquinas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * El paso «Capacidad»: piezas por semana y límites de trabajo de cada técnica
 * elegida. Es acá donde la técnica pasa a ser una de las del taller, con su
 * fila en `capacidades_tecnica`.
 *
 * @phpstan-type Campo array{etiqueta: string, unidad: string, ejemplo: string, valor: string}
 * @phpstan-type Fila array{clave: string, etiqueta: string, icono: array{0: string, 1: string}, campos: list<Campo>, piezas: string}
 */
final class CapacidadDelAsistente
{
    public const MAXIMO_DE_PIEZAS = 1_000_000;

    public function __construct(
        private readonly TecnicasDelAsistente $tecnicas,
        private readonly CapacidadDeMaquinas $capacidadDeMaquinas,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Una fila por técnica elegida, con lo que ya tenga guardado.
     *
     * @return list<Fila>
     */
    public function filas(Taller $taller): array
    {
        $claves = $this->tecnicas->elegidas($taller);

        $guardadas = CapacidadTecnica::query()
            ->with('tecnica')
            ->where('taller_id', $taller->getKey())
            ->get()
            ->keyBy(static fn (CapacidadTecnica $capacidad): string => $capacidad->tecnica->clave);

        return array_map(function (string $clave) use ($guardadas): array {
            $definicion = TecnicasDelAsistente::definicion($clave);
            $capacidad = $guardadas->get($clave);
            $limites = array_column($capacidad?->limites ?? [], 1, 0);

            return [
                'clave' => $clave,
                'etiqueta' => $definicion['etiqueta'],
                'icono' => $definicion['icono'],
                'piezas' => $capacidad !== null ? (string) $capacidad->declarada_piezas_semana : '',
                'campos' => array_map(static fn (array $limite): array => [
                    'etiqueta' => $limite['etiqueta'],
                    'unidad' => $limite['unidad'],
                    'ejemplo' => $limite['ejemplo'],
                    'valor' => self::sinUnidad((string) ($limites[$limite['guardada']] ?? ''), $limite['unidad']),
                ], $definicion['limites']),
            ];
        }, $claves);
    }

    /**
     * Guarda la capacidad de cada técnica y quita la de las que ya no se
     * eligieron (salvo las que tienen máquinas, que conservan la suya).
     *
     * @param  array<string, array{piezas: int, limites: list<string>}>  $capacidades  clave de la técnica → piezas por semana y límites, en el orden del diseño
     */
    public function guardar(Taller $taller, array $capacidades, Usuario $actor): void
    {
        DB::transaction(function () use ($taller, $capacidades, $actor): void {
            $ids = Tecnica::query()->whereIn('clave', array_keys($capacidades))->pluck('id', 'clave');

            foreach ($capacidades as $clave => $datos) {
                CapacidadTecnica::query()->updateOrCreate(
                    ['taller_id' => $taller->getKey(), 'tecnica_id' => $ids[$clave]],
                    ['declarada_piezas_semana' => $datos['piezas'], 'limites' => self::limitesGuardados($clave, $datos['limites'])],
                );
            }

            $this->quitarLasQueSobran($taller, array_keys($capacidades));

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'capacidad.declarada',
                'Declaró la capacidad semanal del taller',
                implode(', ', array_map(
                    static fn (string $clave, array $datos): string => (TecnicasDelAsistente::definicion($clave)['etiqueta'] ?? $clave).': '.number_format($datos['piezas']),
                    array_keys($capacidades),
                    $capacidades,
                )),
                sujeto: $taller,
                datos: ['piezas_por_semana' => array_map(static fn (array $datos): int => $datos['piezas'], $capacidades)],
                actor: $actor,
                tallerId: $taller->getKey(),
            );
        });
    }

    /**
     * Piezas por semana que declara el taller en total.
     */
    public function totalDeclarado(Taller $taller): int
    {
        return (int) CapacidadTecnica::query()->where('taller_id', $taller->getKey())->sum('declarada_piezas_semana');
    }

    /**
     * Técnicas de las que ya no se quiere capacidad: su fila se borra si no
     * tienen máquinas (con máquinas, la capacidad declarada se queda).
     *
     * @param  list<string>  $claves  las que se conservan
     */
    private function quitarLasQueSobran(Taller $taller, array $claves): void
    {
        $conMaquinas = array_map(
            static fn (CapacidadDeTecnica $capacidad): string => $capacidad->clave,
            array_filter(
                $this->capacidadDeMaquinas->panel($taller)->tecnicas,
                static fn (CapacidadDeTecnica $capacidad): bool => $capacidad->maquinas !== [],
            ),
        );

        CapacidadTecnica::query()
            ->where('taller_id', $taller->getKey())
            ->whereHas('tecnica', static fn (Builder $consulta) => $consulta->whereNotIn('clave', [...$claves, ...$conMaquinas]))
            ->delete();
    }

    /**
     * @param  list<string>  $valores
     * @return list<array{0: string, 1: string}>
     */
    private static function limitesGuardados(string $clave, array $valores): array
    {
        $guardados = [];

        foreach (TecnicasDelAsistente::definicion($clave)['limites'] as $indice => $limite) {
            $valor = trim($valores[$indice] ?? '');

            if ($valor === '') {
                continue;
            }

            $guardados[] = [$limite['guardada'], $limite['unidad'] === 'cm' ? self::sinUnidad($valor, 'cm').' cm' : $valor];
        }

        return $guardados;
    }

    /**
     * «35 x 45 cm» → «35 x 45»: la pantalla muestra la unidad aparte.
     */
    private static function sinUnidad(string $valor, string $unidad): string
    {
        return $unidad === 'cm' ? trim((string) preg_replace('/\s*cm\.?$/iu', '', $valor)) : $valor;
    }
}
