<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\EscalaPrecio;
use App\Models\Catalogo\Servicio;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\PedidoItem;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Servicios del catálogo: crear, editar con sus escalas de precio, pausar y eliminar.
 *
 * Quien llama ya comprobó el permiso `catalogo.gestionar` y la forma de los
 * datos; acá se revisan las reglas que cruzan campos y cada cambio queda en
 * la bitácora. Los precios se leen al cotizar y los pedidos guardan su copia,
 * así que cambiar una escala nunca toca un pedido ya cotizado.
 */
final class GestorDeServicios
{
    private const ETIQUETAS = [
        'nombre' => 'nombre',
        'categoria' => 'categoría',
        'tipo' => 'tipo de producto',
        'sustrato' => 'sustrato',
        'dias' => 'tiempo de producción',
        'minimo' => 'cantidad mínima',
        'activo' => 'estado',
        'colores' => 'colores',
        'tallas' => 'tallas',
        'valores' => 'características',
        'mockup' => 'aprobación de mockup',
        'tinta' => 'tinta adicional',
        'respetar' => 'cantidad mínima obligatoria',
        'escalas' => 'escalas de precio',
    ];

    public function __construct(
        private readonly GestorDeCategorias $categorias,
        private readonly EscalasDeServicio $escalas,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Crea el servicio, o guarda los cambios del que se pasa.
     *
     * @throws ValidationException
     */
    public function guardar(?Servicio $servicio, DatosDeServicio $datos, ?Usuario $actor = null): Servicio
    {
        $this->revisarEscalas($datos->escalas);

        return DB::transaction(function () use ($servicio, $datos, $actor): Servicio {
            $categoria = $this->categorias->resolver($datos->categoria, $actor);
            $caracteristicas = $categoria->caracteristicas()->pluck('clave')->all();

            $atributos = [
                'categoria_id' => $categoria->getKey(),
                'nombre' => $datos->nombre,
                'tipo_producto' => $datos->tipo->value,
                'sustrato' => $datos->sustrato,
                'dias_produccion' => $datos->diasProduccion,
                'cantidad_minima' => $datos->cantidadMinima,
                'activo' => $datos->activo,
                'colores' => array_values(array_intersect(array_keys(Servicio::COLORES), $datos->colores)),
                'tallas' => array_values(array_intersect($datos->tipo->tallas(), $datos->tallas)),
                // El servicio solo guarda el valor de las características que su categoría define.
                'valores_caracteristicas' => array_filter(
                    array_intersect_key($datos->valores, array_flip($caracteristicas)),
                    static fn (string $valor): bool => $valor !== '',
                ),
                'requiere_mockup' => $datos->requiereMockup,
                'cobrar_tinta_adicional' => $datos->cobrarTintaAdicional,
                'respetar_minimo' => $datos->respetarMinimo,
            ];

            if ($servicio === null) {
                $servicio = Servicio::query()->create($atributos);
                $this->guardarEscalas($servicio, $datos->escalas);
                $this->registrarCreacion($servicio, $actor);

                return $servicio;
            }

            $antes = $this->instantanea($servicio);

            $servicio->update($atributos);
            $this->guardarEscalas($servicio, $datos->escalas);
            $this->registrarEdicion($servicio, $antes, $this->instantanea($servicio->refresh()), $actor);

            return $servicio;
        });
    }

    /**
     * Activa un servicio pausado o pausa uno activo.
     */
    public function alternarActivo(Servicio $servicio, ?Usuario $actor = null): Servicio
    {
        $servicio->update(['activo' => ! $servicio->activo]);

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            $servicio->activo ? 'catalogo.servicio_activado' : 'catalogo.servicio_pausado',
            ($servicio->activo ? 'Activó' : 'Pausó')." el servicio «{$servicio->nombre}»",
            sujeto: $servicio,
            actor: $actor,
        );

        return $servicio;
    }

    /**
     * Elimina el servicio (borrado lógico). Si algún pedido lo usa no se
     * puede: los pedidos conservan su copia del precio y la descripción, pero
     * el servicio tiene que seguir existiendo; hay que pausarlo.
     *
     * @throws ValidationException
     */
    public function eliminar(Servicio $servicio, ?Usuario $actor = null): void
    {
        if (PedidoItem::query()->where('servicio_id', $servicio->getKey())->exists()) {
            throw ValidationException::withMessages([
                'servicio' => 'Este servicio tiene pedidos, así que no se puede eliminar. Pausalo para que nadie más lo cotice.',
            ]);
        }

        $servicio->delete();

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'catalogo.servicio_eliminado',
            "Eliminó el servicio «{$servicio->nombre}»",
            sujeto: $servicio,
            actor: $actor,
        );
    }

    /**
     * @param  list<array{desde: int, hasta: int|null, precio: int}>  $escalas
     *
     * @throws ValidationException
     */
    private function revisarEscalas(array $escalas): void
    {
        if ($escalas === []) {
            throw ValidationException::withMessages(['escalas' => 'Agregá al menos una escala de precio.']);
        }

        if (count($escalas) > EscalasDeServicio::MAXIMO) {
            throw ValidationException::withMessages(['escalas' => 'Un servicio puede tener hasta '.EscalasDeServicio::MAXIMO.' escalas de precio.']);
        }

        if ($errores = $this->escalas->errores($escalas)) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * Deja exactamente estas escalas, de la de menos piezas a la de más.
     *
     * @param  list<array{desde: int, hasta: int|null, precio: int}>  $escalas
     */
    private function guardarEscalas(Servicio $servicio, array $escalas): void
    {
        usort($escalas, static fn (array $a, array $b): int => $a['desde'] <=> $b['desde']);

        EscalaPrecio::query()->where('servicio_id', $servicio->getKey())->delete();

        foreach ($escalas as $orden => $escala) {
            EscalaPrecio::query()->create([
                'taller_id' => $servicio->taller_id,
                'servicio_id' => $servicio->getKey(),
                'desde' => $escala['desde'],
                'hasta' => $escala['hasta'],
                'precio_centavos' => $escala['precio'],
                'orden' => $orden,
            ]);
        }
    }

    /**
     * Lo que se compara para saber qué cambió, en la forma en que se muestra.
     *
     * @return array<string, mixed>
     */
    private function instantanea(Servicio $servicio): array
    {
        $servicio->load(['categoria', 'escalas']);

        return [
            'nombre' => $servicio->nombre,
            'categoria' => $servicio->categoria->nombre,
            'tipo' => $servicio->tipo_producto,
            'sustrato' => (string) $servicio->sustrato,
            'dias' => $servicio->dias_produccion,
            'minimo' => $servicio->cantidad_minima,
            'activo' => $servicio->activo ? 'activo' : 'pausado',
            'colores' => $servicio->colores,
            'tallas' => $servicio->tallas,
            'valores' => $servicio->valores_caracteristicas,
            'mockup' => $servicio->requiere_mockup,
            'tinta' => $servicio->cobrar_tinta_adicional,
            'respetar' => $servicio->respetar_minimo,
            'escalas' => $servicio->escalas
                ->map(static fn (EscalaPrecio $escala): string => $escala->desde.'–'.($escala->hasta ?? '∞').': '.EscalasDeServicio::quetzales($escala->precio_centavos))
                ->all(),
        ];
    }

    private function registrarCreacion(Servicio $servicio, ?Usuario $actor): void
    {
        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'catalogo.servicio_creado',
            "Creó el servicio «{$servicio->nombre}»",
            sujeto: $servicio,
            actor: $actor,
        );
    }

    /**
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $despues
     */
    private function registrarEdicion(Servicio $servicio, array $antes, array $despues, ?Usuario $actor): void
    {
        $cambios = [];

        foreach ($despues as $campo => $valor) {
            if ($valor !== $antes[$campo]) {
                $cambios[$campo] = ['antes' => $antes[$campo], 'despues' => $valor];
            }
        }

        if ($cambios === []) {
            return;
        }

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'catalogo.servicio_actualizado',
            "Editó el servicio «{$servicio->nombre}»",
            'Cambió: '.implode(', ', array_map(static fn (string $campo): string => self::ETIQUETAS[$campo], array_keys($cambios))),
            sujeto: $servicio,
            datos: $cambios,
            actor: $actor,
        );
    }
}
