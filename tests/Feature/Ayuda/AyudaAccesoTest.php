<?php

namespace Tests\Feature\Ayuda;

use App\Enums\ClaveRol;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Suscripcion;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Quién entra a la Ayuda y cómo responde la pantalla: todos los roles del
 * taller, con el skeleton de carga y el panel para escribir a soporte.
 */
class AyudaAccesoTest extends TestCase
{
    use PruebaDeAyuda;

    /**
     * @return array<string, array{ClaveRol}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno],
            'Gerente' => [ClaveRol::Gerente],
            'Ventas' => [ClaveRol::Ventas],
            'Operario' => [ClaveRol::Operario],
        ];
    }

    #[DataProvider('roles')]
    public function test_todos_los_roles_del_taller_entran_a_la_ayuda(ClaveRol $rol): void
    {
        $this->sembrarAyuda();
        $taller = $this->crearTaller();
        $usuario = $this->crearMiembro($taller, $rol);

        $this->entrarComo($usuario, $taller)
            ->get(route('taller.ayuda'))
            ->assertOk()
            ->assertSee('21 preguntas frecuentes sobre cómo usar el sistema')
            ->assertSee('Escribir a soporte');
    }

    public function test_la_ruta_es_get_ayuda_y_pide_el_permiso_de_ayuda(): void
    {
        $ruta = app('router')->getRoutes()->getByName('taller.ayuda');

        $this->assertSame('ayuda', $ruta->uri());
        $this->assertContains('can:ayuda.ver', $ruta->gatherMiddleware());
    }

    public function test_la_pantalla_responde_con_el_skeleton_y_los_temas_con_su_conteo(): void
    {
        $this->sembrarAyuda();
        $taller = $this->crearTaller();

        $respuesta = $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route('taller.ayuda'))
            ->assertOk()
            ->assertSee('Cargando las preguntas frecuentes…')
            ->assertSee('aria-busy="true"', false)
            ->assertSee('¿No resolviste tu duda?');

        $this->assertEnOrden(['Todas', '21', 'Primeros pasos', '2', 'Pedidos y entregas', '4', 'Catálogo y precios', '4'], $respuesta->getContent());
    }

    public function test_un_invitado_va_al_ingreso(): void
    {
        $this->get('/ayuda')->assertRedirect(route('acceso.ingresar'));
    }

    public function test_una_cuenta_interna_no_entra_a_la_ayuda_del_taller(): void
    {
        $this->actingAs($this->crearInterno())->get('/ayuda')->assertNotFound();
    }

    public function test_con_un_pago_pendiente_la_ayuda_sigue_disponible(): void
    {
        $this->sembrarAyuda();
        $taller = $this->crearTaller();
        Suscripcion::query()->where('taller_id', $taller->getKey())->update(['estado' => EstadoSuscripcion::Pendiente]);

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get(route('taller.ayuda'))
            ->assertOk()
            ->assertSee('Escribir a soporte');
    }
}
