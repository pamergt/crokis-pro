<?php

namespace Tests\Feature\Entregas;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Pedidos\Entregas;
use Livewire\Features\SupportLazyLoading\SupportLazyLoading;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Quién entra a Entregas, quién solo mira y el paso por la petición real
 * (ruta, middleware y carga diferida).
 */
class EntregasAccesoTest extends PruebaDeEntregas
{
    /**
     * @return array<string, array{ClaveRol, bool}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno, true],
            'Gerente' => [ClaveRol::Gerente, true],
            'Ventas solo mira' => [ClaveRol::Ventas, true],
            'Operario no entra' => [ClaveRol::Operario, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_la_ruta_deja_entrar_a_quien_puede_ver_pedidos(ClaveRol $rol, bool $entra): void
    {
        $persona = $rol === ClaveRol::Dueno ? $this->duenio : $this->crearMiembro($this->taller, $rol);

        $respuesta = $this->entrarComo($persona, $this->taller)->get(route('taller.pedidos.entregas.solo'));

        $entra ? $respuesta->assertOk()->assertSee('Pedidos') : $respuesta->assertForbidden();
    }

    public function test_sin_iniciar_sesion_manda_a_ingresar(): void
    {
        $this->get(route('taller.pedidos.entregas.solo'))->assertRedirect();
    }

    public function test_una_persona_interna_no_entra_al_workspace_del_taller(): void
    {
        $interno = $this->crearInterno();

        $this->actingAs($interno)->get(route('taller.pedidos.entregas.solo'))->assertForbidden();
    }

    public function test_la_carga_diferida_responde_con_el_skeleton_y_despues_trae_el_tablero(): void
    {
        SupportLazyLoading::$disableWhileTesting = false;
        $this->pedido(['cliente' => 'Gimnasio Titán']);

        $html = $this->entrarComo($this->duenio, $this->taller)->get(route('taller.pedidos.entregas.solo'))->assertOk()->getContent();

        $this->assertStringContainsString('Cargando las entregas', $html);
        $this->assertStringNotContainsString('Gimnasio Titán', $html);

        $this->trabajarEn($this->taller, $this->duenio);
        $componente = Livewire::test(Entregas::class);
        preg_match("/__lazyLoad\('([^']+)'\)/", html_entity_decode($componente->html()), $carga);

        $this->assertNotEmpty($carga, 'El skeleton debería traer la llamada que carga el tablero.');

        $componente->call('__lazyLoad', $carga[1])
            ->assertSee('Gimnasio Titán')
            ->assertSee('Por salir del taller');
    }

    public function test_el_panel_del_envio_va_dentro_de_la_pestana(): void
    {
        $this->pedido();
        $this->trabajarEn($this->taller, $this->duenio);

        Livewire::withoutLazyLoading()->test(Entregas::class)->assertSeeLivewire('taller.pedidos.entregas-envio');
    }
}
