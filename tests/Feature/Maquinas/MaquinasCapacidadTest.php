<?php

namespace Tests\Feature\Maquinas;

use App\Livewire\Taller\Maquinas\Capacidad;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Services\Auditoria\Bitacora;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Máquinas y capacidad → Capacidad por técnica: lo declarado contra lo real,
 * los avisos y el ajuste de la capacidad declarada.
 */
class MaquinasCapacidadTest extends TestCase
{
    use CreaMaquinas;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
        $this->taller = $this->crearTaller();
    }

    public function test_dibuja_declarada_real_maquinas_y_limites_de_cada_tecnica(): void
    {
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo 8']);
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo 6']);
        $this->capacidad('serigrafia', 2_400, 2_050, [['Máx. colores', '8'], ['Área máx.', '35 × 45 cm']]);

        $this->pantalla()
            ->assertSeeInOrder(['Serigrafía', 'Pulpo 8 · Pulpo 6', '2,400 pzas', 'declaradas / semana', 'Declarada', 'Real medida', '2,050 pzas', 'Máx. colores', '8', 'Área máx.', '35 × 45 cm'])
            ->assertSee('Capacidad declarada por vos')
            ->assertSee('Capacidad real medida por Crokis')
            ->assertSee('Medición de las últimas 4 semanas');
    }

    public function test_cuando_lo_real_queda_mas_de_diez_por_ciento_abajo_avisa_y_programa_con_lo_real(): void
    {
        $this->maquina($this->taller, 'serigrafia');
        $this->capacidad('serigrafia', 2_400, 2_050);

        $this->pantalla()
            ->assertSee('Declaraste 2,400 pero salieron 2,050 (15% menos). Crokis programa con el número real para no prometer entregas que no dan.')
            ->assertSeeHtml('border-coral-borde');
    }

    public function test_cuando_lo_real_supera_lo_declarado_sugiere_subirlo(): void
    {
        $this->maquina($this->taller, 'vinil', ['nombre' => 'Plotter de corte', 'tipo' => 'Plotter de corte']);
        $this->capacidad('vinil', 500, 540);

        $this->pantalla()->assertSee('Salieron 8% más de lo que declaraste. Podés subir tu capacidad declarada y aceptar más pedidos por semana.');
    }

    public function test_cuando_van_parejos_lo_dice(): void
    {
        $this->maquina($this->taller, 'vinil', ['nombre' => 'Plotter de corte']);
        $this->capacidad('vinil', 500, 490);

        $this->pantalla()->assertSee('Tu número declarado y el real van parejos. Crokis lo sigue midiendo cada semana.');
    }

    public function test_con_una_maquina_parada_usa_la_capacidad_real_y_lo_explica(): void
    {
        $this->maquina($this->taller, 'laser', ['nombre' => 'Láser CO2', 'activa' => false]);
        $this->capacidad('laser', 400, 300);

        $this->pantalla()->assertSee('1 de tus máquinas de esta técnica está en mantenimiento, así que la capacidad real cayó 25%. Crokis la va a usar mientras siga parada.');
    }

    public function test_con_una_maquina_parada_y_lo_real_por_encima_no_dice_que_cayo(): void
    {
        // Bug del prototipo: decía «cayó 7%» aunque lo real superaba lo declarado.
        $this->maquina($this->taller, 'bordado', ['nombre' => 'Bordadora 6', 'activa' => false]);
        $this->capacidad('bordado', 900, 960);

        $this->pantalla()
            ->assertSee('1 de tus máquinas de esta técnica está en mantenimiento. Crokis va a programar con la capacidad real mientras siga parada.')
            ->assertDontSee('cayó');
    }

    public function test_sin_medicion_todavia_lo_dice_y_no_inventa_una_cifra(): void
    {
        $this->maquina($this->taller, 'sublimacion', ['nombre' => 'Impresora']);
        $this->capacidad('sublimacion', 700, null);

        $this->pantalla()
            ->assertSee('Sin medir')
            ->assertSee('Todavía no hay una medición de las últimas 4 semanas. Mientras tanto, Crokis programa con lo que declaraste.');
    }

    public function test_una_tecnica_sin_maquinas_pero_con_capacidad_lo_aclara(): void
    {
        $this->capacidad('bordado', 900, 900);

        $this->pantalla()->assertSee('Sin máquinas registradas');
    }

    public function test_las_barras_comparten_la_escala_de_la_cifra_mas_grande(): void
    {
        $this->maquina($this->taller, 'serigrafia');
        $this->maquina($this->taller, 'bordado', ['nombre' => 'Bordadora']);
        $this->capacidad('serigrafia', 2_000, 1_000);
        $this->capacidad('bordado', 1_000, 500);

        $this->pantalla()
            ->assertSeeHtml('style="width: 100%"')
            ->assertSeeHtml('style="width: 50%"')
            ->assertSeeHtml('style="width: 25%"');
    }

    public function test_ajustar_sube_y_baja_de_a_50_piezas_con_bitacora(): void
    {
        $this->maquina($this->taller, 'serigrafia');
        $this->capacidad('serigrafia', 2_400, 2_050);

        $this->pantalla()
            ->call('ajustar', 'serigrafia', 1)
            ->assertSee('2,450 pzas')
            ->call('ajustar', 'serigrafia', -1)
            ->call('ajustar', 'serigrafia', -1)
            ->assertSee('2,350 pzas');

        $this->assertSame(2_350, CapacidadTecnica::query()->sole()->declarada_piezas_semana);

        $registros = RegistroAuditoria::query()->where('evento', 'capacidad.ajustada')->orderBy('id')->get();
        $this->assertCount(3, $registros);
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registros[0]->categoria);
        $this->assertEquals(['tecnica' => 'serigrafia', 'antes' => 2_400, 'despues' => 2_450], $registros[0]->datos);
        $this->assertSame($this->taller->id, $registros[0]->taller_id);
    }

    public function test_la_capacidad_declarada_no_baja_de_50(): void
    {
        $this->maquina($this->taller, 'serigrafia');
        $this->capacidad('serigrafia', 70, null);

        $this->pantalla()
            ->call('ajustar', 'serigrafia', -1)
            ->assertSee('50 pzas')
            ->call('ajustar', 'serigrafia', -1);

        $this->assertSame(50, CapacidadTecnica::query()->sole()->declarada_piezas_semana);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'capacidad.ajustada')->count(), 'Sin cambio no hay bitácora.');
    }

    public function test_ajustar_una_tecnica_con_maquinas_pero_sin_capacidad_parte_de_lo_que_suman(): void
    {
        $this->maquina($this->taller, 'serigrafia', ['piezas_por_hora' => 10, 'horas_por_semana' => 12]);

        $this->pantalla()->call('ajustar', 'serigrafia', 1);

        $this->assertSame(150, CapacidadTecnica::query()->sole()->declarada_piezas_semana);
    }

    public function test_ajustar_rechaza_tecnicas_y_pasos_que_no_existen(): void
    {
        $this->maquina($this->taller, 'serigrafia');
        $this->capacidad('serigrafia', 2_400, null);

        $this->pantalla()->call('ajustar', 'confeccion', 1)->assertNotFound();
        $this->pantalla()->call('ajustar', 'serigrafia', 1_000)->assertNotFound();

        $this->assertSame(2_400, CapacidadTecnica::query()->sole()->declarada_piezas_semana);
    }

    public function test_ajustar_solo_toca_la_capacidad_del_propio_taller(): void
    {
        $ajeno = $this->crearTaller();
        $this->maquina($ajeno, 'serigrafia');
        $this->capacidad('serigrafia', 1_000, null, [], $ajeno);
        $this->maquina($this->taller, 'serigrafia');
        $this->capacidad('serigrafia', 2_400, null);

        $this->pantalla()->call('ajustar', 'serigrafia', 1);

        $this->contexto()->usarPlataforma();
        $this->assertSame(1_000, CapacidadTecnica::query()->where('taller_id', $ajeno->id)->sole()->declarada_piezas_semana);
        $this->assertSame(2_450, CapacidadTecnica::query()->where('taller_id', $this->taller->id)->sole()->declarada_piezas_semana);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $limites
     */
    private function capacidad(string $tecnica, int $declarada, ?int $real, array $limites = [], ?Taller $taller = null): void
    {
        CapacidadTecnica::query()->create([
            'taller_id' => ($taller ?? $this->taller)->getKey(),
            'tecnica_id' => $this->tecnica($tecnica)->getKey(),
            'declarada_piezas_semana' => $declarada,
            'real_piezas_semana' => $real,
            'limites' => $limites,
        ]);
    }

    private function pantalla(): Testable
    {
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        return Livewire::withoutLazyLoading()->test(Capacidad::class);
    }
}
