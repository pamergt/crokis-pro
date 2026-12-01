<?php

namespace App\Services\Plataforma\Dashboard;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Enums\TonoDelPanel;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * El buscador de la barra superior del dashboard: talleres por nombre, NIT o
 * correo (el del taller o el de su dueño). Los comodines de LIKE se buscan
 * como texto.
 */
final class BuscadorDeTalleres
{
    public const LARGO_MINIMO = 2;

    public const LARGO_MAXIMO = 80;

    public const LIMITE = 6;

    /**
     * @return list<ResultadoDeBusqueda>
     */
    public function buscar(string $texto, CarbonImmutable $ahora): array
    {
        $texto = mb_substr(trim($texto), 0, self::LARGO_MAXIMO);

        if (mb_strlen($texto) < self::LARGO_MINIMO) {
            return [];
        }

        $patron = '%'.addcslashes($texto, '\\%_').'%';

        return Taller::query()->toBase()
            ->where(function (Builder $coincide) use ($patron): void {
                $coincide->where('nombre', 'ilike', $patron)
                    ->orWhere('nit', 'ilike', $patron)
                    ->orWhere('correo', 'ilike', $patron)
                    ->orWhereExists(function (Builder $dueno) use ($patron): void {
                        $dueno->selectRaw('1')
                            ->from('seguridad.membresias as m')
                            ->join('seguridad.usuarios as u', 'u.id', '=', 'm.usuario_id')
                            ->whereColumn('m.taller_id', 'plataforma.talleres.id')
                            ->where('m.es_principal', true)
                            ->where('u.correo', 'ilike', $patron);
                    });
            })
            ->select(['uuid', 'nombre', 'estado', 'departamento', 'municipio_zona', 'ultima_actividad_at'])
            ->selectSub(
                DB::table('seguridad.membresias as m')
                    ->selectRaw('count(*)')
                    ->whereColumn('m.taller_id', 'plataforma.talleres.id')
                    ->where('m.estado', EstadoMembresia::Activo->value),
                'usuarios',
            )
            ->orderBy('nombre')
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (object $taller): ResultadoDeBusqueda => $this->resultado($taller, $ahora))
            ->all();
    }

    private function resultado(object $taller, CarbonImmutable $ahora): ResultadoDeBusqueda
    {
        $estado = EstadoTaller::from($taller->estado);
        $ultimaActividad = $taller->ultima_actividad_at === null ? null : FormatoDelPanel::instante($taller->ultima_actividad_at);
        $conUso = $ultimaActividad !== null && $ultimaActividad->greaterThanOrEqualTo($ahora->subDays(CifrasDeTalleres::DIAS_CON_USO));

        [$etiqueta, $tono] = match (true) {
            $estado === EstadoTaller::Pendiente => ['Pendiente', TonoDelPanel::Ambar],
            $estado === EstadoTaller::Suspendido => ['Suspendido', TonoDelPanel::Coral],
            $conUso => ['Activo', TonoDelPanel::Exito],
            default => ['Sin uso', TonoDelPanel::Neutro],
        };

        $partes = array_filter(
            [$taller->departamento, $taller->municipio_zona],
            static fn (?string $parte): bool => filled($parte),
        );
        $partes[] = $estado === EstadoTaller::Pendiente
            ? 'invitación enviada'
            : FormatoDelPanel::cantidad((int) $taller->usuarios, 'usuario', 'usuarios');

        return new ResultadoDeBusqueda(
            uuid: $taller->uuid,
            nombre: $taller->nombre,
            iniciales: Usuario::inicialesDe($taller->nombre),
            detalle: implode(' · ', $partes),
            estado: $etiqueta,
            tono: $tono,
        );
    }
}
