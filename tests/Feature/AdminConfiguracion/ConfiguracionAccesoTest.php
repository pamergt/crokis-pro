<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Enums\ClaveRol;
use App\Livewire\Admin\Configuracion\Auditoria;
use App\Livewire\Admin\Configuracion\Correos;
use App\Livewire\Admin\Configuracion\Flags;
use App\Livewire\Admin\Configuracion\General;
use App\Livewire\Admin\Configuracion\Transportistas;

class ConfiguracionAccesoTest extends PruebaDeConfiguracionAdmin
{
    private const SECCIONES = ['general', 'correos', 'transportistas', 'flags', 'auditoria'];

    public function test_el_super_admin_entra_a_cada_seccion_y_ve_las_cinco_en_el_menu(): void
    {
        $this->entrarComo($this->admin);

        $this->get('/admin/configuracion')
            ->assertOk()
            ->assertSee('Ajustes internos de la plataforma')
            ->assertSeeInOrder(['General', 'Correos del sistema', 'Transportistas', 'Feature flags', 'Auditoría']);

        foreach (self::SECCIONES as $seccion) {
            $this->get("/admin/configuracion/{$seccion}")->assertOk();
        }
    }

    public function test_la_seccion_marcada_en_la_url_es_la_de_la_pagina(): void
    {
        $this->entrarComo($this->admin);

        $this->get('/admin/configuracion/flags')->assertOk()->assertSee('Buscar función o clave');
        $this->get('/admin/configuracion/auditoria')->assertOk()->assertSee('Buscar en el registro');
        $this->get('/admin/configuracion/transportistas')->assertOk()->assertSee('Buscar transportista');
        $this->get('/admin/configuracion/general')->assertOk()->assertSee('Buscar ajuste');
        $this->get('/admin/configuracion/correos')->assertOk()->assertSee('Buscar ajuste');
    }

    public function test_soporte_recibe_403_en_todas_las_secciones(): void
    {
        $soporte = $this->crearInterno(ClaveRol::Soporte);
        $this->entrarComo($soporte);

        $this->get('/admin/configuracion')->assertForbidden();

        foreach (self::SECCIONES as $seccion) {
            $this->get("/admin/configuracion/{$seccion}")->assertForbidden();
        }

        // Tampoco llega a ningún componente por una petición de Livewire.
        foreach ([General::class, Correos::class, Transportistas::class, Flags::class, Auditoria::class] as $componente) {
            $this->pantalla($componente, $soporte)->assertForbidden();
        }
    }

    public function test_soporte_no_ve_configuracion_en_el_menu(): void
    {
        $this->entrarComo($this->crearInterno(ClaveRol::Soporte));

        $this->get('/admin/talleres')->assertDontSee('/admin/configuracion', false);
    }

    public function test_una_persona_de_taller_recibe_404_y_un_visitante_va_al_ingreso(): void
    {
        $this->get('/admin/configuracion')->assertRedirect('/ingresar');

        $this->entrarComo($this->duenoDe($this->crearTaller()))->get('/admin/configuracion')->assertNotFound();
    }

    public function test_una_seccion_que_no_existe_es_404(): void
    {
        $this->entrarComo($this->admin)->get('/admin/configuracion/impuestos')->assertNotFound();
    }

    public function test_quien_solo_puede_ver_no_ve_auditoria_ni_puede_cambiar_nada(): void
    {
        $this->darPermisosASoporte('admin.configuracion.ver');
        $soloVe = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($soloVe)->get('/admin/configuracion')
            ->assertOk()
            ->assertSee('Transportistas')
            ->assertDontSee('Auditoría');
        $this->get('/admin/configuracion/auditoria')->assertForbidden();

        // Ve las secciones de solo lectura, sin «Editar», y ninguna acción lo deja cambiar.
        foreach ([General::class, Correos::class, Transportistas::class, Flags::class] as $componente) {
            $this->pantalla($componente, $soloVe)->assertOk()->assertDontSee('wire:click="editar"', false)->call('editar')->assertForbidden();
            $this->pantalla($componente, $soloVe)->call('guardar')->assertForbidden();
        }

        $this->pantalla(Correos::class, $soloVe)->call('enviarPrueba', 'stock')->assertForbidden();
        $this->pantalla(Correos::class, $soloVe)->call('alternar', 'stock')->assertForbidden();
        $this->pantalla(Transportistas::class, $soloVe)->call('alternar', 'cargo')->assertForbidden();
        $this->pantalla(Transportistas::class, $soloVe)->call('agregar')->assertForbidden();
        $this->pantalla(Transportistas::class, $soloVe)->call('editarTransportista', 'cargo')->assertForbidden();
        $this->pantalla(Transportistas::class, $soloVe)->call('guardarTransportista')->assertForbidden();
        $this->pantalla(Transportistas::class, $soloVe)->call('eliminar')->assertForbidden();
        $this->pantalla(Flags::class, $soloVe)->call('alternar', 'reportes.v2')->assertForbidden();
        $this->pantalla(Flags::class, $soloVe)->call('abrirAlcance', 'reportes.v2')->assertForbidden();
        $this->pantalla(Flags::class, $soloVe)->call('guardarAlcance')->assertForbidden();
        $this->pantalla(Auditoria::class, $soloVe)->assertForbidden();
    }

    public function test_quien_puede_ver_la_auditoria_pero_no_la_configuracion_no_entra(): void
    {
        $this->darPermisosASoporte('admin.auditoria.ver');
        $soporte = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($soporte)->get('/admin/configuracion/auditoria')->assertForbidden();
    }

    public function test_quien_puede_gestionar_pero_no_ver_la_auditoria_sigue_sin_verla(): void
    {
        $this->darPermisosASoporte('admin.configuracion.ver', 'admin.configuracion.gestionar');
        $gestor = $this->crearInterno(ClaveRol::Soporte);

        $this->entrarComo($gestor)->get('/admin/configuracion/transportistas')->assertOk();
        $this->get('/admin/configuracion/auditoria')->assertForbidden();
        $this->pantalla(Auditoria::class, $gestor)->assertForbidden();
    }
}
