<?php

namespace Tests\Feature\Finanzas;

use App\Enums\CategoriaDeGasto;
use App\Livewire\Taller\FinanzasGastoNuevo;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Finanzas\Gasto;
use App\Services\Finanzas\RegistradorDeGastos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * El panel «Registrar gasto» y el servicio que guarda: lo que valida, lo
 * que registra y la bitácora.
 */
class GastosRegistroTest extends TestCase
{
    use PruebaDeFinanzas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararFinanzas();
    }

    private function panel(): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::test(FinanzasGastoNuevo::class);
    }

    private function llenar(Testable $panel, array $cambios = []): Testable
    {
        $datos = $cambios + [
            'concepto' => 'Tinta plastisol blanca',
            'montoCentavos' => 45_050,
            'fecha' => '2026-11-30',
            'categoria' => 'insumos',
            'proveedor' => 'Distribuidora Gráfica',
            'nota' => 'Cuatro galones',
        ];

        foreach ($datos as $campo => $valor) {
            $panel->set($campo, $valor);
        }

        return $panel;
    }

    // --- Lo que propone al abrir -----------------------------------------------------

    public function test_abre_con_la_fecha_de_hoy_el_monto_en_cero_y_insumos(): void
    {
        $this->panel()
            ->assertSet('fecha', '2026-12-01')
            ->assertSet('montoCentavos', 0)
            ->assertSet('categoria', 'insumos')
            ->assertSee('Registrar gasto')
            ->assertSee('Guardar gasto')
            ->assertSee('Tintas, hilos, prendas en blanco')
            ->assertSee('Proveedor (opcional)')
            ->assertSee('Nota (opcional)');
    }

    public function test_elegir_una_categoria_muestra_que_entra_en_ella(): void
    {
        $this->panel()->set('categoria', 'servicios')->assertSee('Luz, agua, internet y teléfono.');
    }

    public function test_la_fecha_de_hoy_es_la_del_taller_y_no_la_de_utc(): void
    {
        // 03:00 UTC del 1 de diciembre son las 21:00 del 30 de noviembre en Guatemala.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00:00', 'UTC'));

        $this->panel()->assertSet('fecha', '2026-11-30')->assertSeeHtml('max="2026-11-30"');
    }

    // --- Guardar -------------------------------------------------------------------

    public function test_guarda_el_gasto_en_el_taller_con_quien_lo_registro(): void
    {
        $this->llenar($this->panel())
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDispatched('gastos-actualizados')
            ->assertDispatched('cerrar-gasto');

        $gasto = Gasto::query()->sole();

        $this->assertSame($this->taller->getKey(), $gasto->taller_id);
        $this->assertSame($this->gerente->getKey(), $gasto->registrado_por_id);
        $this->assertSame('Tinta plastisol blanca', $gasto->concepto);
        $this->assertSame(CategoriaDeGasto::Insumos, $gasto->categoria);
        $this->assertSame(45_050, $gasto->monto_centavos);
        $this->assertSame('2026-11-30', $gasto->fecha->toDateString());
        $this->assertSame('Distribuidora Gráfica', $gasto->proveedor);
        $this->assertSame('Cuatro galones', $gasto->nota);
        $this->assertFalse($gasto->estaAnulado());
        $this->assertTrue(Str::isUuid($gasto->uuid));
    }

    public function test_proveedor_y_nota_son_opcionales_y_el_texto_se_recorta(): void
    {
        $this->llenar($this->panel(), ['concepto' => '  Renta de diciembre  ', 'categoria' => 'renta', 'proveedor' => '', 'nota' => '   '])
            ->call('guardar')
            ->assertHasNoErrors();

        $gasto = Gasto::query()->sole();

        $this->assertSame('Renta de diciembre', $gasto->concepto);
        $this->assertNull($gasto->proveedor);
        $this->assertNull($gasto->nota);
    }

    public function test_la_fecha_de_hoy_se_acepta(): void
    {
        $this->llenar($this->panel(), ['fecha' => '2026-12-01'])->call('guardar')->assertHasNoErrors();

        $this->assertSame(1, Gasto::query()->count());
    }

    public function test_deja_su_linea_en_la_bitacora(): void
    {
        $this->llenar($this->panel())->call('guardar');

        $gasto = Gasto::query()->sole();
        $registro = RegistroAuditoria::query()->where('evento', RegistradorDeGastos::EVENTO_REGISTRADO)->sole();

        $this->assertSame('taller', $registro->categoria);
        $this->assertSame($this->gerente->getKey(), $registro->usuario_id);
        $this->assertSame($this->taller->getKey(), $registro->taller_id);
        $this->assertSame($gasto->getKey(), $registro->sujeto_id);
        $this->assertSame('Registró un gasto de Q 450.50 en Insumos', $registro->descripcion);
        $this->assertSame('Tinta plastisol blanca · Distribuidora Gráfica', $registro->detalle);
        $this->assertSame(45_050, $registro->datos['monto_centavos']);
    }

    // --- Validaciones --------------------------------------------------------------

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function datosNoValidos(): array
    {
        return [
            'monto en cero' => [['montoCentavos' => 0], 'montoCentavos', 'Poné el monto que gastaste.'],
            'monto negativo' => [['montoCentavos' => -500], 'montoCentavos', 'Poné el monto que gastaste.'],
            'monto sobre el tope' => [['montoCentavos' => 10_000_000_000], 'montoCentavos', 'Ese monto es demasiado grande.'],
            'fecha futura' => [['fecha' => '2026-12-02'], 'fecha', 'La fecha del gasto no puede ser futura.'],
            'fecha vacía' => [['fecha' => ''], 'fecha', 'Poné la fecha del gasto.'],
            'fecha que no es fecha' => [['fecha' => 'ayer'], 'fecha', 'Poné una fecha válida.'],
            'fecha imposible' => [['fecha' => '2026-02-31'], 'fecha', 'Poné una fecha válida.'],
            'fecha de antes del 2000' => [['fecha' => '1999-12-31'], 'fecha', 'Poné una fecha válida.'],
            'categoría inventada' => [['categoria' => 'viajes'], 'categoria', 'Elegí la categoría del gasto.'],
            'categoría vacía' => [['categoria' => ''], 'categoria', 'Elegí la categoría del gasto.'],
            'concepto vacío' => [['concepto' => ''], 'concepto', 'Contanos en qué se gastó.'],
            'concepto de espacios' => [['concepto' => '    '], 'concepto', 'Contanos en qué se gastó.'],
            'concepto muy largo' => [['concepto' => str_repeat('a', 161)], 'concepto', 'El concepto es muy largo (máximo 160 caracteres).'],
            'proveedor muy largo' => [['proveedor' => str_repeat('a', 121)], 'proveedor', 'El nombre del proveedor es muy largo (máximo 120 caracteres).'],
            'nota muy larga' => [['nota' => str_repeat('a', 256)], 'nota', 'La nota es muy larga (máximo 255 caracteres).'],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('datosNoValidos')]
    public function test_un_dato_no_valido_muestra_su_error_y_no_guarda(array $cambios, string $campo, string $mensaje): void
    {
        $this->llenar($this->panel(), $cambios)
            ->call('guardar')
            ->assertHasErrors([$campo])
            ->assertSee($mensaje)
            ->assertNotDispatched('cerrar-gasto');

        $this->assertSame(0, Gasto::query()->count());
    }

    public function test_los_limites_exactos_se_aceptan(): void
    {
        $this->llenar($this->panel(), [
            'montoCentavos' => RegistradorDeGastos::MONTO_MAXIMO_CENTAVOS,
            'fecha' => '2000-01-01',
            'concepto' => str_repeat('c', 160),
            'proveedor' => str_repeat('p', 120),
            'nota' => str_repeat('n', 255),
        ])->call('guardar')->assertHasNoErrors();

        $this->assertSame(1, Gasto::query()->count());
    }

    // --- El servicio no confía en el panel -----------------------------------------

    public function test_el_servicio_rechaza_lo_que_el_panel_deberia_haber_frenado(): void
    {
        $this->trabajarEn($this->taller, $this->dueno);
        $registrador = app(RegistradorDeGastos::class);
        $hoy = CarbonImmutable::parse('2026-12-01');

        foreach ([
            ['monto' => 0, 'fecha' => $hoy, 'campo' => 'montoCentavos'],
            ['monto' => 100, 'fecha' => $hoy->addDay(), 'campo' => 'fecha'],
        ] as $caso) {
            try {
                $registrador->registrar($this->dueno, CategoriaDeGasto::Otros, 'Algo', $caso['monto'], $caso['fecha']);
                $this->fail('Debió rechazar el gasto.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($caso['campo'], $error->errors());
            }
        }

        $this->assertSame(0, Gasto::query()->count());
    }

    // --- Borde de zona horaria -----------------------------------------------------

    public function test_a_las_nueve_de_la_noche_del_30_el_1_de_diciembre_todavia_es_futuro(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00:00', 'UTC'));

        $this->llenar($this->panel(), ['fecha' => '2026-12-01'])->call('guardar')->assertHasErrors(['fecha']);
        $this->llenar($this->panel(), ['fecha' => '2026-11-30'])->call('guardar')->assertHasNoErrors();

        $this->assertSame(['2026-11-30'], Gasto::query()->get()->map(fn (Gasto $g) => $g->fecha->toDateString())->all());
    }

    // --- Quién puede ---------------------------------------------------------------

    public function test_ventas_y_el_operario_no_pueden_guardar_un_gasto(): void
    {
        foreach ([$this->ventas, $this->operario] as $persona) {
            $this->trabajarEn($this->taller, $persona);

            Livewire::test(FinanzasGastoNuevo::class)->assertForbidden();
        }

        $this->assertSame(0, Gasto::query()->count());
    }
}
