<?php

namespace Tests\Feature\Ayuda;

use App\Enums\ClaveRol;
use App\Livewire\Taller\AyudaPreguntas;
use App\Models\Soporte\PreguntaFrecuente;
use App\Models\Soporte\VotoPregunta;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Las preguntas frecuentes en pantalla: la lista agrupada, la búsqueda, los
 * temas, los enlaces según el rol y el «¿Te sirvió?».
 */
class AyudaPreguntasTest extends TestCase
{
    use PruebaDeAyuda;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sembrarAyuda();
    }

    /** Las preguntas son de carga diferida: en las pruebas se montan de una vez. */
    private function preguntas(): Testable
    {
        return Livewire::withoutLazyLoading()->test(AyudaPreguntas::class);
    }

    public function test_muestra_los_siete_temas_con_sus_21_preguntas_y_la_primera_abierta(): void
    {
        $this->como($this->crearTaller());

        $componente = $this->preguntas()
            ->assertSet('abierta', 'por-donde-empiezo')
            ->assertSee('¿Cómo cambio mi contraseña?')
            ->assertSee('Registrá tus máquinas con su rendimiento aproximado.')
            ->assertDontSee('No encontramos nada');

        $this->assertEnOrden(['Todas', '21', 'Primeros pasos', 'Pedidos y entregas', 'Catálogo y precios', 'Producción y capacidad', 'Inventario', 'Cobros', 'Cuenta y equipo'], $componente->html());
        $this->assertEnOrden(['¿Por dónde empiezo si acabo de entrar?', '¿Puedo usar el sistema sin llenar todo de una vez?', '¿Cómo registro un pedido nuevo?'], $componente->html());
    }

    public function test_los_pasos_se_numeran_y_las_preguntas_sin_pasos_no_dibujan_la_caja(): void
    {
        $this->como($this->crearTaller());

        $vista = $this->preguntas()->html();

        $this->assertSame(5, preg_match_all('/<ol /', $vista), 'cinco preguntas traen pasos; las otras 16 no dibujan la caja');
        $this->assertStringContainsString('Entrá a Configuración › Usuarios y roles.', $vista);
    }

    public function test_elegir_un_tema_filtra_y_cierra_la_pregunta_abierta(): void
    {
        $this->como($this->crearTaller());

        $this->preguntas()
            ->call('elegirTema', 'dinero')
            ->assertSet('tema', 'dinero')
            ->assertSet('abierta', null)
            ->assertSee('¿Cómo registro un anticipo del 50%?')
            ->assertDontSee('¿Cómo registro un pedido nuevo?')
            ->call('elegirTema', 'todos')
            ->assertSee('¿Cómo registro un pedido nuevo?');
    }

    public function test_un_tema_que_no_existe_se_ignora_y_el_tema_no_se_cambia_desde_el_navegador(): void
    {
        $this->como($this->crearTaller());

        $this->preguntas()
            ->call('elegirTema', 'no-existe')
            ->assertSet('tema', 'todos')
            ->assertSee('¿Cómo registro un pedido nuevo?');

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->preguntas()->set('tema', 'dinero');
    }

    public function test_la_busqueda_filtra_sin_distinguir_tildes_y_cierra_la_pregunta_abierta(): void
    {
        $this->como($this->crearTaller());

        $this->preguntas()
            ->set('consulta', 'CONTRASENA')
            ->assertSet('abierta', null)
            ->assertSee('¿Cómo cambio mi contraseña?')
            ->assertSee('¿Cómo invito a alguien de mi equipo?')
            ->assertDontSee('¿Cómo registro un pedido nuevo?');
    }

    public function test_sin_resultados_dice_que_no_encontro_nada_y_ver_todas_vuelve_al_inicio(): void
    {
        $this->como($this->crearTaller());

        $this->preguntas()
            ->call('elegirTema', 'cuenta')
            ->set('consulta', 'zzzqqq')
            ->assertSee('No encontramos nada sobre "zzzqqq"')
            ->assertSee('Probá con otra palabra, o escribinos y te contestamos con la respuesta a tu caso.')
            ->assertSee('Ver todas las preguntas')
            ->assertDontSee('¿Cómo cambio mi contraseña?')
            ->call('verTodas')
            ->assertSet('consulta', '')
            ->assertSet('tema', 'todos')
            ->assertSet('abierta', 'por-donde-empiezo')
            ->assertDontSee('No encontramos nada')
            ->assertSee('¿Cómo cambio mi contraseña?');
    }

    public function test_el_texto_buscado_se_escapa_y_se_limita(): void
    {
        $this->como($this->crearTaller());

        $componente = $this->preguntas()->set('consulta', '<b>x</b>');

        $componente->assertSee('No encontramos nada sobre "&lt;b&gt;x&lt;/b&gt;"', false)->assertDontSee('<b>x</b>', false);

        $componente->set('consulta', str_repeat('a', 300));
        $this->assertSame(100, mb_strlen($componente->get('consulta')));
    }

    public function test_el_enlace_a_un_modulo_solo_se_dibuja_si_el_rol_puede_entrar(): void
    {
        $taller = $this->crearTaller();
        $this->como($taller, ClaveRol::Dueno);

        $this->preguntas()
            ->assertSee('Ir a Máquinas y capacidad')
            ->assertSee('Ir a Pedidos')
            ->assertSee('Ir a Catálogo')
            ->assertSee('Ir a Configuración')
            ->assertSee('Ir a Mi cuenta')
            ->assertSee('href="'.route('taller.maquinas').'"', false)
            ->assertSee('href="'.route('taller.configuracion').'"', false)
            ->assertSee('href="'.route('taller.cuenta').'"', false);
    }

    public function test_un_rol_sin_acceso_al_modulo_no_ve_su_enlace(): void
    {
        $taller = $this->crearTaller();
        $this->como($taller, ClaveRol::Ventas);

        // Ventas entra a Pedidos, Catálogo y (sus propios cobros en) Finanzas, pero no a Máquinas, Producción, Inventario ni Configuración.
        $this->preguntas()
            ->assertSee('Ir a Pedidos')
            ->assertSee('Ir a Catálogo')
            ->assertSee('Ir a Finanzas')
            ->assertSee('Ir a Mi cuenta')
            ->assertDontSee('Ir a Máquinas y capacidad')
            ->assertDontSee('Ir a Producción')
            ->assertDontSee('Ir a Inventario')
            ->assertDontSee('Ir a Configuración')
            ->assertSee('¿Por dónde empiezo si acabo de entrar?');
    }

    public function test_un_operario_solo_ve_los_enlaces_a_pedidos_produccion_y_su_cuenta(): void
    {
        $this->como($this->crearTaller(), ClaveRol::Operario);

        $this->preguntas()
            ->assertSee('Ir a Pedidos')
            ->assertSee('Ir a Producción')
            ->assertSee('Ir a Mi cuenta')
            ->assertDontSee('Ir a Catálogo')
            ->assertDontSee('Ir a Máquinas y capacidad')
            ->assertDontSee('Ir a Finanzas')
            ->assertDontSee('Ir a Configuración');
    }

    public function test_votar_guarda_el_voto_de_la_persona_y_cambiarlo_lo_actualiza(): void
    {
        $taller = $this->crearTaller();
        $usuario = $this->como($taller);
        $pregunta = PreguntaFrecuente::query()->where('clave', 'punto-de-reorden')->sole();

        $componente = $this->preguntas()
            ->assertSee('¿Te sirvió esta respuesta?')
            ->call('votar', 'punto-de-reorden', true)
            ->assertSee('Gracias, nos sirve saberlo.');

        $voto = VotoPregunta::query()->where('usuario_id', $usuario->id)->sole();
        $this->assertSame($pregunta->id, $voto->pregunta_id);
        $this->assertTrue($voto->util);

        $componente->call('votar', 'punto-de-reorden', false)->assertSee('Contanos qué falta con el botón de soporte.');

        $voto = VotoPregunta::query()->where('usuario_id', $usuario->id)->sole();
        $this->assertFalse($voto->util, 'votar otra vez cambia el voto, no suma uno nuevo');
    }

    public function test_cada_persona_tiene_su_voto_y_ve_solo_el_suyo(): void
    {
        $taller = $this->crearTaller();
        $ana = $this->como($taller, ClaveRol::Gerente);
        $this->preguntas()->call('votar', 'punto-de-reorden', false);

        $luis = $this->como($taller, ClaveRol::Ventas);
        $this->preguntas()->call('votar', 'punto-de-reorden', true);

        $this->assertSame(2, VotoPregunta::query()->count());
        $this->assertFalse((bool) VotoPregunta::query()->where('usuario_id', $ana->id)->value('util'));
        $this->assertTrue((bool) VotoPregunta::query()->where('usuario_id', $luis->id)->value('util'));

        $this->trabajarEn($taller, $ana);
        $this->preguntas()->assertSee('Contanos qué falta con el botón de soporte.');
    }

    public function test_el_voto_es_de_la_persona_aunque_cambie_de_taller(): void
    {
        $uno = $this->crearTaller();
        $otro = $this->crearTaller();
        $persona = $this->como($uno);
        $this->crearMiembro($otro, ClaveRol::Ventas, usuario: $persona);

        $this->preguntas()->call('votar', 'punto-de-reorden', true);

        $this->trabajarEn($otro, $persona);
        $this->preguntas()->call('votar', 'punto-de-reorden', false);

        $this->assertSame(1, VotoPregunta::query()->count());
    }

    public function test_no_se_puede_votar_una_pregunta_que_no_existe_o_esta_inactiva(): void
    {
        $this->como($this->crearTaller());
        PreguntaFrecuente::query()->where('clave', 'punto-de-reorden')->update(['activa' => false]);

        foreach (['punto-de-reorden', 'no-existe', '1'] as $clave) {
            try {
                $this->preguntas()->call('votar', $clave, true);
                $this->fail("Se pudo votar «{$clave}».");
            } catch (ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, VotoPregunta::query()->count());
    }

    public function test_una_cuenta_interna_no_usa_las_preguntas_del_taller(): void
    {
        $this->actingAs($this->crearInterno());

        $this->preguntas()->assertForbidden();
    }
}
