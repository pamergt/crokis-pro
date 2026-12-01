<?php

namespace Tests\Feature\Maquinas;

use App\Livewire\Taller\Maquinas\Lista;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Máquinas y capacidad → Máquinas: las tarjetas, su rendimiento y el
 * interruptor que saca una máquina de la agenda o la devuelve.
 */
class MaquinasListaTest extends TestCase
{
    use CreaMaquinas;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
        $this->taller = $this->crearTaller();
    }

    public function test_dibuja_una_tarjeta_por_maquina_con_su_ficha_y_su_rendimiento(): void
    {
        $this->maquina($this->taller, 'dtf', [
            'nombre' => 'Prensa de calor 40 × 60', 'tipo' => 'Prensa de calor plana', 'cantidad' => 2,
            'piezas_por_hora' => 60, 'horas_por_semana' => 36, 'especificaciones' => [['Área de prensa', '40 × 60 cm']],
        ]);
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo 8', 'piezas_por_hora' => 180, 'horas_por_semana' => 40]);

        $this->lista()
            ->assertSeeInOrder(['Pulpo 8', 'Serigrafía · Pulpo automático', 'Estaciones', '180 piezas por hora · 40 h disponibles por semana', 'Disponible para programar'])
            ->assertSeeInOrder(['Prensa de calor 40 × 60', '2 unidades', 'Transfer DTF · Prensa de calor plana', 'Área de prensa', '40 × 60 cm', '60 piezas por hora cada una · 36 h por semana'])
            ->assertSee('Activa')
            ->assertSee('Agregar máquina')
            ->assertDontSee('En mantenimiento');
    }

    public function test_el_resumen_cuenta_maquinas_unidades_activas_y_en_mantenimiento(): void
    {
        $this->maquina($this->taller, 'serigrafia', ['cantidad' => 2]);
        $this->maquina($this->taller, 'bordado', ['nombre' => 'Bordadora', 'activa' => false]);
        $this->maquina($this->taller, 'laser', ['nombre' => 'Láser', 'activa' => false]);

        $this->lista()
            ->assertSee('3 máquinas · 4 unidades')
            ->assertSee('1 máquina activa')
            ->assertSee('2 en mantenimiento');
    }

    public function test_una_maquina_en_mantenimiento_dice_desde_cuando_y_por_que(): void
    {
        $this->maquina($this->taller, 'bordado', ['nombre' => 'Bordadora 6', 'piezas_por_hora' => 22, 'activa' => false, 'mantenimiento_desde' => '2026-09-02']);
        $this->maquina($this->taller, 'laser', ['nombre' => 'Láser', 'piezas_por_hora' => 30, 'activa' => false, 'nota_mantenimiento' => 'esperando lente']);

        $this->lista()
            ->assertSee('22 piezas por hora · en mantenimiento desde el 2 sep')
            ->assertSee('30 piezas por hora · en mantenimiento, esperando lente')
            ->assertSee('Fuera de la agenda')
            ->assertSee('En mantenimiento');
    }

    public function test_ordena_las_maquinas_por_tecnica_y_luego_por_antiguedad(): void
    {
        $this->maquina($this->taller, 'laser', ['nombre' => 'Láser']);
        $this->maquina($this->taller, 'bordado', ['nombre' => 'Bordadora']);
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo B']);
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo A']);

        $this->lista()->assertSeeInOrder(['Pulpo B', 'Pulpo A', 'Bordadora', 'Láser']);
    }

    public function test_el_skeleton_llega_antes_que_los_datos_y_no_consulta_maquinas(): void
    {
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo propio']);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        DB::enableQueryLog();
        $componente = Livewire::test(Lista::class)
            ->assertSee('Cargando tus máquinas…')
            ->assertDontSee('Pulpo propio');

        $this->assertEmpty(array_filter(
            DB::getQueryLog(),
            static fn (array $consulta): bool => str_contains($consulta['query'], '"produccion"'),
        ));

        preg_match("/__lazyLoad\('([^']+)'\)/", html_entity_decode($componente->html()), $carga);

        $componente->call('__lazyLoad', $carga[1])
            ->assertDontSee('Cargando tus máquinas…')
            ->assertSee('Pulpo propio');
    }

    public function test_poner_en_mantenimiento_pide_el_motivo_y_la_saca_de_la_agenda(): void
    {
        $maquina = $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo 8']);
        $dueno = $this->duenoDe($this->taller);

        $this->lista($dueno)
            ->call('alternar', $maquina->uuid)
            ->assertSet('pausando', $maquina->uuid)
            ->assertSee('Poner en mantenimiento')
            ->assertSee('«Pulpo 8» sale de la agenda')
            ->assertDontSee('trabajos programados')
            ->set('nota', '  esperando un repuesto  ')
            ->call('ponerEnMantenimiento')
            ->assertHasNoErrors()
            ->assertSet('pausando', null)
            ->assertSee('Fuera de la agenda')
            ->assertDispatched('subtitulo', texto: '1 máquina · 1 unidad · 0 de 6 técnicas activas');

        $maquina->refresh();

        $this->assertFalse($maquina->activa);
        $this->assertSame('2026-09-09', $maquina->mantenimiento_desde->toDateString());
        $this->assertSame('esperando un repuesto', $maquina->nota_mantenimiento);

        $registro = RegistroAuditoria::query()->where('evento', 'maquina.mantenimiento')->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($dueno->id, $registro->usuario_id);
        $this->assertSame('esperando un repuesto', $registro->detalle);
    }

    public function test_poner_en_mantenimiento_sin_motivo_es_valido_y_cancelar_no_cambia_nada(): void
    {
        $maquina = $this->maquina($this->taller);

        $this->lista()
            ->call('alternar', $maquina->uuid)
            ->call('cancelar')
            ->assertSet('pausando', null)
            ->assertDontSee('Poner en mantenimiento');

        $this->assertTrue($maquina->fresh()->activa);

        $this->lista()->call('alternar', $maquina->uuid)->call('ponerEnMantenimiento')->assertHasNoErrors();

        $this->assertFalse($maquina->fresh()->activa);
        $this->assertNull($maquina->fresh()->nota_mantenimiento);
    }

    public function test_el_motivo_no_puede_pasar_de_255_caracteres(): void
    {
        $maquina = $this->maquina($this->taller);

        $this->lista()
            ->call('alternar', $maquina->uuid)
            ->set('nota', str_repeat('a', 256))
            ->call('ponerEnMantenimiento')
            ->assertHasErrors(['nota' => 'max'])
            ->assertSee('La nota no puede tener más de 255 caracteres.');

        $this->assertTrue($maquina->fresh()->activa);
    }

    public function test_la_ventana_avisa_cuando_la_maquina_tiene_trabajos_programados(): void
    {
        $maquina = $this->maquina($this->taller);
        $this->trabajo($this->taller, $maquina, '2026-09-10', 'pendiente');
        $this->trabajo($this->taller, $maquina, '2026-09-08', 'pendiente');

        $this->lista()
            ->call('alternar', $maquina->uuid)
            ->assertSee('Hay 1 trabajo en esta máquina de hoy en adelante');
    }

    public function test_una_maquina_en_mantenimiento_vuelve_a_la_agenda_con_un_toque(): void
    {
        $maquina = $this->maquina($this->taller, 'bordado', ['activa' => false, 'mantenimiento_desde' => '2026-09-02', 'nota_mantenimiento' => 'lente']);

        $this->lista()
            ->call('alternar', $maquina->uuid)
            ->assertSet('pausando', null)
            ->assertSee('Disponible para programar')
            ->assertDispatched('subtitulo');

        $maquina->refresh();

        $this->assertTrue($maquina->activa);
        $this->assertNull($maquina->mantenimiento_desde);
        $this->assertNull($maquina->nota_mantenimiento);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'maquina.reactivada')->count());
    }

    public function test_una_transicion_que_ya_ocurrio_se_rechaza_en_el_servidor(): void
    {
        $maquina = $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo 8']);

        // Dos pestañas: mientras una pide el motivo, la otra ya sacó la máquina de la agenda.
        $componente = $this->lista()->call('alternar', $maquina->uuid);
        $maquina->forceFill(['activa' => false])->save();

        $componente->call('ponerEnMantenimiento')
            ->assertHasErrors('maquina')
            ->assertSee('«Pulpo 8» ya está en mantenimiento.');

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'maquina.mantenimiento')->count());
    }

    private function lista(?Usuario $usuario = null): Testable
    {
        $this->trabajarEn($this->taller, $usuario ?? $this->duenoDe($this->taller));

        return Livewire::withoutLazyLoading()->test(Lista::class);
    }
}
