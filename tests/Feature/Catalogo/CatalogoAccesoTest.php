<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use Tests\TestCase;

/**
 * Quién entra a cada pantalla del Catálogo: ver pide `catalogo.ver`;
 * crear un servicio, `catalogo.gestionar`.
 */
class CatalogoAccesoTest extends TestCase
{
    use PreparaCatalogo;

    private Taller $taller;

    private Taller $ajeno;

    private Servicio $servicio;

    private Servicio $servicioAjeno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearListasGlobales();

        $this->taller = $this->crearTaller();
        $this->ajeno = $this->crearTaller();
        $this->servicio = $this->crearServicio($this->crearCategoria($this->taller, 'Serigrafía'), 'Playera serigrafía 1 color');
        $this->servicioAjeno = $this->crearServicio($this->crearCategoria($this->ajeno, 'Serigrafía'), 'Servicio de otro taller');
    }

    public function test_un_visitante_va_al_ingreso(): void
    {
        $this->get(route('taller.catalogo'))->assertRedirect('/ingresar');
        $this->get(route('taller.catalogo.servicio.nuevo'))->assertRedirect('/ingresar');
    }

    public function test_el_dueno_y_el_gerente_entran_a_todo(): void
    {
        foreach ([$this->duenoDe($this->taller), $this->crearMiembro($this->taller, ClaveRol::Gerente)] as $usuario) {
            $this->entrarComo($usuario, $this->taller);

            $this->get('/catalogo')->assertOk();
            $this->get('/catalogo/servicios/nuevo')->assertOk()->assertSee('Crear servicio');
            $this->get("/catalogo/servicios/{$this->servicio->uuid}")->assertOk()->assertSee('Guardar cambios');
        }
    }

    public function test_la_pagina_responde_con_el_skeleton_y_la_lista_llega_despues(): void
    {
        $this->entrarComo($this->duenoDe($this->taller));

        $this->get('/catalogo')
            ->assertOk()
            ->assertSee('Cargando el catálogo…')
            ->assertDontSee('Playera serigrafía 1 color');
    }

    public function test_ventas_ve_el_catalogo_pero_no_puede_crear_ni_cambiar(): void
    {
        $this->entrarComo($this->crearMiembro($this->taller, ClaveRol::Ventas));

        $this->get('/catalogo')->assertOk();
        $this->get('/catalogo/servicios/nuevo')->assertForbidden();
        $this->get("/catalogo/servicios/{$this->servicio->uuid}")
            ->assertOk()
            ->assertSee('solo quien administra el catálogo lo puede cambiar')
            ->assertDontSee('Guardar cambios')
            ->assertDontSee('Eliminar servicio');
    }

    public function test_el_operario_no_entra_al_catalogo(): void
    {
        $this->entrarComo($this->crearMiembro($this->taller, ClaveRol::Operario));

        $this->get('/catalogo')->assertForbidden();
        $this->get('/catalogo/servicios/nuevo')->assertForbidden();
        $this->get("/catalogo/servicios/{$this->servicio->uuid}")->assertForbidden();
    }

    public function test_un_servicio_de_otro_taller_no_se_abre(): void
    {
        $this->entrarComo($this->duenoDe($this->taller));

        $this->get("/catalogo/servicios/{$this->servicioAjeno->uuid}")->assertNotFound();
    }

    public function test_la_ruta_del_servicio_solo_acepta_uuid(): void
    {
        $this->entrarComo($this->duenoDe($this->taller));

        $this->get("/catalogo/servicios/{$this->servicio->id}")->assertNotFound();
        $this->get('/catalogo/servicios/no-es-un-uuid')->assertNotFound();
    }

    public function test_un_usuario_interno_no_entra_al_catalogo_del_taller(): void
    {
        $this->actingAs($this->crearInterno());

        $this->get('/catalogo')->assertNotFound();
    }
}
