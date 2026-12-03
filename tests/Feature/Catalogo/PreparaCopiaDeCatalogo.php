<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * La empresa de las pruebas de «Copiar de otra sucursal»: una persona con dos
 * sucursales, la de destino (donde administra el catálogo) y la de origen, que
 * ya tiene catálogo. Todo se crea con ámbito de plataforma, antes de limitar la
 * prueba a la sucursal de destino con `trabajarEn()`.
 */
trait PreparaCopiaDeCatalogo
{
    use PreparaCatalogo;

    protected Taller $destino;

    protected Taller $origen;

    /** Dueña de la sucursal de destino y, en la de origen, ventas (le basta `catalogo.ver`). */
    protected Usuario $persona;

    protected function prepararSucursales(ClaveRol $rolEnElOrigen = ClaveRol::Ventas): void
    {
        $this->crearListasGlobales();

        $this->destino = $this->crearTaller(['nombre' => 'Visión Digital · Zona 10']);
        $this->origen = $this->crearTaller(['nombre' => 'Visión Digital · Centro']);
        $this->persona = $this->duenoDe($this->destino);
        $this->crearMiembro($this->origen, $rolEnElOrigen, usuario: $this->persona);

        $this->llenarCatalogoDelOrigen();
    }

    /**
     * Tres categorías: Serigrafía con dos servicios (uno pausado), Bordado con uno
     * y Sublimación sin servicios. Bordado cambió una característica de las que
     * trae su técnica, para comprobar que se copia lo que la categoría tiene.
     */
    protected function llenarCatalogoDelOrigen(): void
    {
        $serigrafia = $this->crearCategoria($this->origen, 'Serigrafía');
        $bordado = $this->crearCategoria($this->origen, 'Bordado', 'bordado');
        $this->crearCategoria($this->origen, 'Sublimación', 'sublimacion');

        $bordado->caracteristicas()->detach(Caracteristica::query()->where('clave', 'puntadas')->value('id'));
        $bordado->caracteristicas()->attach(Caracteristica::query()->where('clave', 'acabado')->value('id'), ['orden' => 9, 'taller_id' => $this->origen->id]);

        $this->crearServicio($serigrafia, 'Playera serigrafía 1 color', [
            'tipo_producto' => 'playera',
            'sustrato' => 'Playera algodón 100%',
            'dias_produccion' => 3,
            'cantidad_minima' => 12,
            'activo' => true,
            'colores' => ['Blanco', 'Negro'],
            'tallas' => ['S', 'M', 'L'],
            'valores_caracteristicas' => ['tintas' => 'Hasta 4 tintas', 'ubicacion' => 'Pecho izquierdo'],
            'requiere_mockup' => true,
            'cobrar_tinta_adicional' => true,
            'respetar_minimo' => true,
        ], [[1, 49, 4_500], [50, 99, 3_800], [100, null, 3_200]]);

        $this->crearServicio($serigrafia, 'Bolsa de manta', [
            'tipo_producto' => 'bolsa_manta',
            'sustrato' => null,
            'dias_produccion' => 1,
            'activo' => false,
            'requiere_mockup' => false,
        ], [[1, null, 3_500]]);

        $this->crearServicio($bordado, 'Gorra bordada', [
            'tipo_producto' => 'gorra',
            'sustrato' => 'Gabardina',
            'dias_produccion' => 5,
            'cantidad_minima' => 6,
            'colores' => ['Rojo'],
            'tallas' => ['Ajustable'],
            'valores_caracteristicas' => ['hilos' => 'Hasta 12 hilos', 'posicion' => 'Frente', 'acabado' => 'Mate'],
        ], [[1, 35, 6_500], [36, null, 5_800]]);
    }

    /**
     * Corre algo con acceso a todos los talleres (para mirar el origen o el destino a la vez) y vuelve al ámbito anterior.
     *
     * @template T
     *
     * @param  callable(): T  $tarea
     * @return T
     */
    protected function enPlataforma(callable $tarea): mixed
    {
        return $this->contexto()->comoPlataforma($tarea);
    }

    /**
     * Servicios de un taller con sus escalas, para comparar.
     *
     * @return list<array<string, mixed>>
     */
    protected function servicios(Taller $taller): array
    {
        return $this->enPlataforma(fn (): array => Servicio::query()
            ->with(['categoria', 'escalas'])
            ->where('taller_id', $taller->id)
            ->orderBy('id')
            ->get()
            ->map(fn (Servicio $servicio): array => [
                'categoria' => $servicio->categoria->nombre,
                'nombre' => $servicio->nombre,
                'tipo_producto' => $servicio->tipo_producto,
                'sustrato' => $servicio->sustrato,
                'dias_produccion' => $servicio->dias_produccion,
                'cantidad_minima' => $servicio->cantidad_minima,
                'activo' => $servicio->activo,
                'colores' => $servicio->colores,
                'tallas' => $servicio->tallas,
                'valores_caracteristicas' => $servicio->valores_caracteristicas,
                'requiere_mockup' => $servicio->requiere_mockup,
                'cobrar_tinta_adicional' => $servicio->cobrar_tinta_adicional,
                'respetar_minimo' => $servicio->respetar_minimo,
                'escalas' => $servicio->escalas->map(fn ($escala): array => [$escala->desde, $escala->hasta, $escala->precio_centavos, $escala->orden])->all(),
            ])
            ->all());
    }

    /**
     * Categorías de un taller con técnica y características, para comparar.
     *
     * @return list<array<string, mixed>>
     */
    protected function categorias(Taller $taller): array
    {
        return $this->enPlataforma(fn (): array => Categoria::query()
            ->with(['tecnica', 'caracteristicas'])
            ->where('taller_id', $taller->id)
            ->orderBy('orden')
            ->orderBy('id')
            ->get()
            ->map(fn (Categoria $categoria): array => [
                'nombre' => $categoria->nombre,
                'tecnica' => $categoria->tecnica?->clave,
                'orden' => $categoria->orden,
                'caracteristicas' => $categoria->caracteristicas->pluck('clave')->all(),
            ])
            ->all());
    }

    /**
     * Cuántas filas del catálogo hay en cada tabla de un taller.
     *
     * @return array{categorias: int, servicios: int, escalas: int, caracteristicas: int}
     */
    protected function conteos(Taller $taller): array
    {
        return $this->enPlataforma(fn (): array => [
            'categorias' => DB::table('catalogo.categorias')->where('taller_id', $taller->id)->count(),
            'servicios' => DB::table('catalogo.servicios')->where('taller_id', $taller->id)->count(),
            'escalas' => DB::table('catalogo.escalas_precio')->where('taller_id', $taller->id)->count(),
            'caracteristicas' => DB::table('catalogo.categoria_caracteristica')->where('taller_id', $taller->id)->count(),
        ]);
    }
}
