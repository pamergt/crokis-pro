<?php

namespace App\Services\Catalogo;

use App\Enums\EstadoTaller;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Qué sucursales puede leer una persona para copiar su catálogo, y esa lectura.
 *
 * Solo cuentan las suyas: con membresía activa, en un taller que no está
 * suspendido ni eliminado, y con `catalogo.ver` en el rol que tiene ALLÁ (el rol
 * es por sucursal). Quien del equipo de Crokis entra como un taller para dar
 * soporte no puede: su sesión es de ese taller y no mueve datos entre las
 * sucursales de la persona. La lectura se hace dentro del ámbito del taller de origen,
 * con su membresía, así que el scope de Eloquent y Row-Level Security siguen
 * valiendo; lo que sale es un contenido en memoria, sin ids ni uuids.
 */
final class CopiaDeCatalogoLectura
{
    public const PERMISO_DE_ORIGEN = 'catalogo.ver';

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly GestorSesiones $sesiones,
        private readonly Request $request,
    ) {}

    /**
     * Las membresías desde las que la persona puede copiar hacia ese taller, por nombre de sucursal.
     *
     * @return Collection<int, Membresia> con `taller` y `rol` cargados
     */
    public function membresiasDeOrigen(Usuario $usuario, Taller $destino): Collection
    {
        if (! $usuario->esDeTaller() || ! $usuario->estaActivo() || $this->sesiones->impersonadorDe($this->request) !== null) {
            return new Collection;
        }

        return $usuario->membresiasVigentes()
            ->with(['taller', 'rol'])
            ->where('taller_id', '!=', $destino->getKey())
            ->get()
            ->filter(static fn (Membresia $membresia): bool => $membresia->taller->estado !== EstadoTaller::Suspendido
                && $membresia->rol->permite(self::PERMISO_DE_ORIGEN))
            ->sortBy(static fn (Membresia $membresia): string => Str::lower(Str::ascii($membresia->taller->nombre)))
            ->values();
    }

    /**
     * Lee el catálogo de una de esas sucursales.
     *
     * @param  string  $origenUuid  uuid del taller de origen
     *
     * @throws CopiaDeCatalogoNoDisponible
     */
    public function leer(Usuario $usuario, Taller $destino, string $origenUuid): CopiaDeCatalogoContenido
    {
        $membresia = Str::isUuid($origenUuid)
            ? $this->membresiasDeOrigen($usuario, $destino)->first(static fn (Membresia $membresia): bool => $membresia->taller->uuid === $origenUuid)
            : null;

        if ($membresia === null) {
            throw new CopiaDeCatalogoNoDisponible('Esa sucursal no está entre las tuyas, o ya no podés ver su catálogo.');
        }

        $categorias = $this->contexto->comoTaller(
            $membresia->taller,
            function () use ($usuario): array {
                // El mismo permiso, comprobado con el rol de la persona en ESTA sucursal.
                if (! Gate::forUser($usuario)->allows(self::PERMISO_DE_ORIGEN)) {
                    throw new CopiaDeCatalogoNoDisponible('Ya no podés ver el catálogo de esa sucursal.');
                }

                return $this->categorias();
            },
            $membresia,
        );

        return new CopiaDeCatalogoContenido($membresia->taller, $categorias);
    }

    /**
     * Las categorías del taller del ámbito actual con sus servicios, en el orden del catálogo.
     *
     * @return list<CopiaDeCatalogoCategoria>
     */
    private function categorias(): array
    {
        $servicios = Servicio::query()->with('escalas')->orderBy('id')->get()->groupBy('categoria_id');

        return Categoria::query()
            ->with(['tecnica', 'caracteristicas'])
            ->orderBy('orden')
            ->orderBy('id')
            ->get()
            ->map(fn (Categoria $categoria): CopiaDeCatalogoCategoria => new CopiaDeCatalogoCategoria(
                nombre: $categoria->nombre,
                tecnica: $categoria->tecnica?->clave,
                caracteristicas: $categoria->caracteristicas->pluck('clave')->all(),
                servicios: $servicios->get($categoria->getKey(), new Collection)
                    ->map(fn (Servicio $servicio): CopiaDeCatalogoServicio => $this->servicio($servicio))
                    ->all(),
            ))
            ->all();
    }

    private function servicio(Servicio $servicio): CopiaDeCatalogoServicio
    {
        return new CopiaDeCatalogoServicio(
            nombre: $servicio->nombre,
            tipoProducto: $servicio->tipo_producto,
            sustrato: $servicio->sustrato,
            diasProduccion: $servicio->dias_produccion,
            cantidadMinima: $servicio->cantidad_minima,
            activo: $servicio->activo,
            colores: $servicio->colores,
            tallas: $servicio->tallas,
            valores: $servicio->valores_caracteristicas,
            requiereMockup: $servicio->requiere_mockup,
            cobrarTintaAdicional: $servicio->cobrar_tinta_adicional,
            respetarMinimo: $servicio->respetar_minimo,
            escalas: $servicio->escalas
                ->map(static fn (EscalaPrecio $escala): array => ['desde' => $escala->desde, 'hasta' => $escala->hasta, 'precio' => $escala->precio_centavos])
                ->all(),
        );
    }
}
