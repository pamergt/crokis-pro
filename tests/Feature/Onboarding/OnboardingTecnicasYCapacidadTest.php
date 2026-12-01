<?php

namespace Tests\Feature\Onboarding;

use App\Livewire\Taller\Onboarding\Capacidad;
use App\Livewire\Taller\Onboarding\Tecnicas;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Asistente de alta → «Técnicas» y «Capacidad»: lo que elige el taller se
 * vuelve su capacidad por técnica.
 */
class OnboardingTecnicasYCapacidadTest extends TestCase
{
    use PreparaAsistente;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->conDatos($this->tallerNuevo());
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));
    }

    /**
     * @return array<string, CapacidadTecnica>
     */
    private function capacidades(): array
    {
        return CapacidadTecnica::query()->with('tecnica')->get()->keyBy(fn (CapacidadTecnica $capacidad): string => $capacidad->tecnica->clave)->all();
    }

    // --- Técnicas --------------------------------------------------------------

    public function test_ofrece_las_nueve_tecnicas_del_diseno_con_su_nombre(): void
    {
        Livewire::test(Tecnicas::class)
            ->assertSee('Impresión en transfer')
            ->assertSee('Impresión directa a la prenda')
            ->assertSee('Vinil textil')
            ->assertSee('Grabado láser')
            ->assertSee('Costura y confección')
            ->assertSee('Otra técnica')
            ->assertSet('elegidas', []);
    }

    public function test_una_tecnica_desactivada_en_el_catalogo_ya_no_se_ofrece(): void
    {
        Tecnica::query()->where('clave', 'laser')->update(['activa' => false]);

        Livewire::test(Tecnicas::class)
            ->assertDontSee('Grabado láser')
            ->call('alternar', 'laser')
            ->assertSet('elegidas', []);
    }

    public function test_marcar_y_desmarcar_una_tecnica(): void
    {
        Livewire::test(Tecnicas::class)
            ->call('alternar', 'bordado')
            ->call('alternar', 'serigrafia')
            ->assertSet('elegidas', ['bordado', 'serigrafia'])
            ->call('alternar', 'bordado')
            ->assertSet('elegidas', ['serigrafia']);
    }

    public function test_sin_elegir_ninguna_no_deja_seguir(): void
    {
        Livewire::test(Tecnicas::class)
            ->call('continuar')
            ->assertHasErrors(['elegidas'])
            ->assertSee('Elegí al menos una técnica para seguir.')
            ->assertNoRedirect();

        $this->assertNull($this->taller->refresh()->onboarding_paso);
    }

    public function test_continuar_guarda_la_eleccion_en_el_orden_del_diseno_y_sigue_a_capacidad(): void
    {
        Livewire::test(Tecnicas::class)
            ->call('alternar', 'bordado')
            ->call('alternar', 'dtf')
            ->call('alternar', 'serigrafia')
            ->call('continuar')
            ->assertRedirect(route('taller.onboarding', 'capacidad'));

        $this->taller->refresh()->mergeCasts(['onboarding_tecnicas' => 'array']);

        $this->assertSame(['serigrafia', 'dtf', 'bordado'], $this->taller->onboarding_tecnicas);
        $this->assertSame('capacidad', $this->taller->onboarding_paso);
        // Todavía no hay capacidad: las filas se crean en el paso siguiente.
        $this->assertSame([], $this->capacidades());
    }

    public function test_al_volver_al_paso_se_ven_marcadas_las_que_ya_eligio(): void
    {
        $this->conTecnicas($this->taller, ['dtf', 'laser']);

        Livewire::test(Tecnicas::class)->assertSet('elegidas', ['dtf', 'laser']);
    }

    public function test_guardar_y_salir_deja_la_eleccion_aunque_este_vacia(): void
    {
        $this->conTecnicas($this->taller, ['dtf']);

        Livewire::test(Tecnicas::class)
            ->call('alternar', 'dtf')
            ->dispatch('onboarding-guardar-y-salir')
            ->assertRedirect(route('taller.inicio'));

        $this->taller->refresh()->mergeCasts(['onboarding_tecnicas' => 'array']);

        $this->assertSame([], $this->taller->onboarding_tecnicas);
    }

    // --- Capacidad -------------------------------------------------------------

    public function test_pide_la_capacidad_solo_de_las_tecnicas_elegidas_con_sus_limites(): void
    {
        $this->conTecnicas($this->taller, ['serigrafia', 'bordado', 'confeccion']);

        Livewire::test(Capacidad::class)
            ->assertSee('Es aproximado')
            ->assertSee('Máximo de colores')
            ->assertSee('Área máxima de bordado')
            ->assertSee('Máximo de hilos')
            ->assertSee('Tallas que manejás')
            ->assertDontSee('Ancho máximo de la película')
            ->assertSet('capacidades.bordado.limites', ['', '']);
    }

    public function test_el_numero_de_piezas_tiene_que_ser_mayor_que_cero(): void
    {
        $this->conTecnicas($this->taller, ['serigrafia', 'dtf']);

        Livewire::test(Capacidad::class)
            ->set('capacidades.serigrafia.piezas', '0')
            ->set('capacidades.dtf.piezas', 'muchas')
            ->call('continuar')
            ->assertHasErrors(['capacidades.serigrafia.piezas', 'capacidades.dtf.piezas'])
            ->assertSee('Poné un número mayor que cero.')
            ->assertNoRedirect();

        $this->assertSame([], $this->capacidades());
    }

    public function test_otra_tecnica_pide_saber_cual_es(): void
    {
        $this->conTecnicas($this->taller, ['otra']);

        Livewire::test(Capacidad::class)
            ->set('capacidades.otra.piezas', '100')
            ->call('continuar')
            ->assertHasErrors(['capacidades.otra.limites.0'])
            ->assertSee('Contanos cuál es la técnica.')
            ->set('capacidades.otra.limites.0', 'Tampografía')
            ->call('continuar')
            ->assertHasNoErrors();

        $this->assertSame([['Técnica', 'Tampografía']], $this->capacidades()['otra']->limites);
    }

    public function test_continuar_crea_la_capacidad_de_cada_tecnica_con_sus_limites_y_sigue_a_maquinas(): void
    {
        $this->conTecnicas($this->taller);

        Livewire::test(Capacidad::class)
            ->set('capacidades.serigrafia.piezas', '1,200')
            ->set('capacidades.serigrafia.limites.0', '6')
            ->set('capacidades.dtf.piezas', '900')
            ->set('capacidades.dtf.limites.0', '58 cm')
            ->set('capacidades.bordado.piezas', '600')
            ->set('capacidades.bordado.limites.0', '20 x 30')
            ->call('continuar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.onboarding', 'maquinas'));

        $capacidades = $this->capacidades();

        $this->assertEqualsCanonicalizing(['serigrafia', 'dtf', 'bordado'], array_keys($capacidades));
        $this->assertSame(1200, $capacidades['serigrafia']->declarada_piezas_semana);
        $this->assertSame([['Máx. colores', '6']], $capacidades['serigrafia']->limites);
        $this->assertSame([['Ancho máx.', '58 cm']], $capacidades['dtf']->limites);
        // El bordado deja vacío el límite de hilos: solo se guarda el que se escribió.
        $this->assertSame([['Área máx.', '20 x 30 cm']], $capacidades['bordado']->limites);
        $this->assertSame('maquinas', $this->taller->refresh()->onboarding_paso);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'capacidad.declarada')->count());
    }

    public function test_al_volver_al_paso_se_ve_lo_ya_declarado_sin_la_unidad(): void
    {
        $this->conTecnicas($this->taller, ['dtf']);
        CapacidadTecnica::query()->create([
            'taller_id' => $this->taller->getKey(),
            'tecnica_id' => Tecnica::query()->where('clave', 'dtf')->value('id'),
            'declarada_piezas_semana' => 900,
            'limites' => [['Ancho máx.', '58 cm']],
        ]);

        Livewire::test(Capacidad::class)
            ->assertSet('capacidades.dtf.piezas', '900')
            ->assertSet('capacidades.dtf.limites', ['58']);
    }

    public function test_el_navegador_no_puede_agregar_capacidad_de_una_tecnica_que_no_eligio(): void
    {
        $this->conTecnicas($this->taller, ['serigrafia']);

        Livewire::test(Capacidad::class)
            ->set('capacidades.serigrafia.piezas', '500')
            ->set('capacidades.laser', ['piezas' => '999', 'limites' => ['60 x 40']])
            ->call('continuar')
            ->assertHasNoErrors();

        $this->assertSame(['serigrafia'], array_keys($this->capacidades()));
    }

    public function test_si_deja_de_elegir_una_tecnica_su_capacidad_se_quita_salvo_que_tenga_maquinas(): void
    {
        $this->conTecnicas($this->taller);
        $this->conCapacidad($this->taller);
        Maquina::query()->create([
            'taller_id' => $this->taller->getKey(),
            'tecnica_id' => Tecnica::query()->where('clave', 'bordado')->value('id'),
            'nombre' => 'Bordadora industrial',
            'tipo' => 'Bordadora industrial',
            'cantidad' => 1,
            'piezas_por_hora' => 30,
            'horas_por_semana' => 40,
        ]);

        // Ahora solo elige serigrafía: transfer sobra; bordado tiene una máquina y se queda.
        $this->conTecnicas($this->taller, ['serigrafia']);

        Livewire::test(Capacidad::class)->call('continuar')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['serigrafia', 'bordado'], array_keys($this->capacidades()));
    }

    public function test_guardar_y_salir_guarda_las_tecnicas_con_numero_valido_y_deja_las_otras(): void
    {
        $this->conTecnicas($this->taller, ['serigrafia', 'dtf']);

        Livewire::test(Capacidad::class)
            ->set('capacidades.serigrafia.piezas', '800')
            ->set('capacidades.dtf.piezas', '0')
            ->dispatch('onboarding-guardar-y-salir')
            ->assertRedirect(route('taller.inicio'));

        $this->assertSame(['serigrafia'], array_keys($this->capacidades()));
    }
}
