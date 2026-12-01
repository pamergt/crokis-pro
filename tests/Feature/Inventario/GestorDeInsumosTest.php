<?php

namespace Tests\Feature\Inventario;

use App\Enums\ClaveRol;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Services\Inventario\GestorDeInsumos;
use App\Services\Inventario\RegistradorDeMovimientos;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Alta y baja de insumos: lo que se valida, lo que queda guardado y cuándo
 * un insumo se puede eliminar.
 */
class GestorDeInsumosTest extends TestCase
{
    use CreaInventario;

    private Usuario $gerente;

    private Taller $otro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTaller();
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        // Los talleres se crean antes de limitar el ámbito a uno: la base no deja escribir en el ajeno.
        $this->otro = $this->crearTaller();

        $this->trabajarEn($this->taller, $this->gerente);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return [
            'nombre' => 'Playera blanca algodón talla M',
            'categoria' => 'prendas',
            'unidad' => 'unidades',
            'existencia' => '240',
            'punto_reorden' => '100',
            'costo_unitario_centavos' => 2_250,
            'proveedor' => 'Textiles del Sur',
            'avisar_reorden' => true,
            ...$cambios,
        ];
    }

    private function crear(array $cambios = []): Insumo
    {
        return app(GestorDeInsumos::class)->crear($this->gerente, $this->datos($cambios));
    }

    public function test_crea_el_insumo_en_el_taller_con_su_uuid(): void
    {
        $insumo = $this->crear();

        $this->assertSame($this->taller->id, $insumo->taller_id);
        $this->assertSame('Playera blanca algodón talla M', $insumo->nombre);
        $this->assertSame('prendas', $insumo->categoria);
        $this->assertSame('unidades', $insumo->unidad);
        $this->assertSame(240.0, $insumo->existencia);
        $this->assertSame(100.0, $insumo->punto_reorden);
        $this->assertSame(2_250, $insumo->costo_unitario_centavos);
        $this->assertSame('Textiles del Sur', $insumo->proveedor);
        $this->assertTrue($insumo->avisar_reorden);
        $this->assertNotEmpty($insumo->uuid);
        $this->assertSame(540_000, $insumo->valorCentavos());
    }

    public function test_los_campos_vacios_toman_sus_valores_por_defecto(): void
    {
        $insumo = $this->crear(['existencia' => '', 'punto_reorden' => '  ', 'proveedor' => '   ', 'costo_unitario_centavos' => 0]);
        $sinAviso = $this->crear(['nombre' => 'Otra', 'avisar_reorden' => false]);

        $this->assertSame(0.0, $insumo->existencia);
        $this->assertSame(0.0, $insumo->punto_reorden);
        $this->assertNull($insumo->proveedor);
        $this->assertSame(0, $insumo->costo_unitario_centavos);
        $this->assertFalse($sinAviso->avisar_reorden);
    }

    public function test_acepta_decimales_y_recorta_los_espacios_del_nombre(): void
    {
        $insumo = $this->crear(['nombre' => '  Tinta negra  ', 'existencia' => '2.5', 'punto_reorden' => '1,000.25']);

        $this->assertSame('Tinta negra', $insumo->nombre);
        $this->assertSame(2.5, $insumo->existencia);
        $this->assertSame(1_000.25, $insumo->punto_reorden);
    }

    public function test_el_alta_no_crea_movimientos_y_deja_la_existencia_inicial_en_la_bitacora(): void
    {
        $insumo = $this->crear();

        $this->assertSame(0, $insumo->movimientos()->count());

        $registro = RegistroAuditoria::query()->where('evento', 'inventario.insumo_creado')->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->gerente->id, $registro->usuario_id);
        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($insumo->id, $registro->sujeto_id);
        $this->assertSame('Agregó el insumo «Playera blanca algodón talla M» al inventario', $registro->descripcion);
        $this->assertSame('Existencia inicial: 240 unidades · reorden en 100', $registro->detalle);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function datosInvalidos(): array
    {
        return [
            'sin nombre' => [['nombre' => '  '], 'nombre'],
            'nombre largo' => [['nombre' => str_repeat('a', 161)], 'nombre'],
            'categoría inventada' => [['categoria' => 'muebles'], 'categoria'],
            'sin categoría' => [['categoria' => ''], 'categoria'],
            'unidad inventada' => [['unidad' => 'toneladas'], 'unidad'],
            'existencia con letras' => [['existencia' => 'mucha'], 'existencia'],
            'existencia negativa' => [['existencia' => '-1'], 'existencia'],
            'existencia con tres decimales' => [['existencia' => '1.001'], 'existencia'],
            'reorden con letras' => [['punto_reorden' => 'x'], 'punto_reorden'],
            'costo negativo' => [['costo_unitario_centavos' => -1], 'costo_unitario_centavos'],
            'costo exagerado' => [['costo_unitario_centavos' => 100_000_000], 'costo_unitario_centavos'],
            'proveedor largo' => [['proveedor' => str_repeat('a', 121)], 'proveedor'],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('datosInvalidos')]
    public function test_rechaza_los_datos_que_no_son_validos(array $cambios, string $campo): void
    {
        try {
            $this->crear($cambios);
            $this->fail('Debió rechazar los datos.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($campo, $e->errors());
        }

        $this->assertSame(0, Insumo::query()->count());
    }

    public function test_informa_todos_los_errores_a_la_vez(): void
    {
        try {
            $this->crear(['nombre' => '', 'existencia' => 'x', 'punto_reorden' => 'y']);
            $this->fail('Debió rechazar los datos.');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['nombre', 'existencia', 'punto_reorden'], array_keys($e->errors()));
        }
    }

    public function test_no_deja_repetir_el_nombre_sin_distinguir_mayusculas_pero_si_el_de_uno_eliminado(): void
    {
        $primero = $this->crear(['nombre' => 'Hilo negro']);

        try {
            $this->crear(['nombre' => 'HILO NEGRO']);
            $this->fail('Debió rechazar el nombre repetido.');
        } catch (ValidationException $e) {
            $this->assertSame(['nombre' => ['Ya tenés un insumo con ese nombre. Sumale la talla, el color o la medida.']], $e->errors());
        }

        app(GestorDeInsumos::class)->eliminar($this->gerente, $primero);

        $this->assertSame('Hilo negro', $this->crear(['nombre' => 'Hilo negro'])->nombre);
    }

    public function test_el_mismo_nombre_es_valido_en_otro_taller(): void
    {
        $dueno = $this->duenoDe($this->otro);
        $this->crear(['nombre' => 'Hilo negro']);

        $this->trabajarEn($this->otro, $dueno);

        $this->assertSame('Hilo negro', app(GestorDeInsumos::class)->crear($dueno, $this->datos(['nombre' => 'Hilo negro']))->nombre);
    }

    // --- Eliminar -------------------------------------------------------------

    public function test_un_insumo_sin_movimientos_se_elimina_con_borrado_logico_y_bitacora(): void
    {
        $insumo = $this->crear();

        app(GestorDeInsumos::class)->eliminar($this->gerente, $insumo);

        $this->assertSoftDeleted('inventario.insumos', ['id' => $insumo->id]);
        $this->assertSame(0, Insumo::query()->count());
        $this->assertSame(1, Insumo::withTrashed()->count());

        $registro = RegistroAuditoria::query()->where('evento', 'inventario.insumo_eliminado')->sole();
        $this->assertSame('Eliminó el insumo «Playera blanca algodón talla M» del inventario', $registro->descripcion);
        $this->assertSame($this->gerente->id, $registro->usuario_id);
    }

    public function test_un_insumo_con_movimientos_no_se_elimina_y_el_historial_queda_intacto(): void
    {
        $insumo = $this->crear();
        app(RegistradorDeMovimientos::class)->registrar($this->gerente, $insumo, ['tipo' => 'salida', 'cantidad' => '1', 'motivo' => 'merma']);

        try {
            app(GestorDeInsumos::class)->eliminar($this->gerente, $insumo);
            $this->fail('Debió rechazar la baja.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('insumo', $e->errors());
        }

        $this->assertSame(1, Insumo::query()->count());
        $this->assertSame(1, $insumo->movimientos()->count());
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'inventario.insumo_eliminado')->count());
    }

    public function test_no_se_elimina_un_insumo_de_otro_taller(): void
    {
        $this->trabajarEn($this->otro, $this->duenoDe($this->otro));
        $ajeno = $this->insumo($this->otro, 'Tinta ajena');

        $this->trabajarEn($this->taller, $this->gerente);

        $this->expectException(ModelNotFoundException::class);

        app(GestorDeInsumos::class)->eliminar($this->gerente, $ajeno);
    }
}
