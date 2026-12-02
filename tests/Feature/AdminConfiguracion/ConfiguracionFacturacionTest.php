<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Enums\ClaveRol;
use App\Livewire\Admin\Configuracion\General;
use App\Models\Plataforma\Ajuste;
use App\Services\Plataforma\Configuracion\Ajustes;
use Database\Seeders\CatalogosSeeder;
use Illuminate\Support\Facades\Cache;

/**
 * Configuración → General → «Facturación y cobros»: la razón social, el NIT y la dirección
 * fiscal de quien cobra, las instrucciones de pago y la leyenda del comprobante de cobro.
 * Mismo molde que el resto de General: solo lectura hasta «Editar», un guardado con
 * bitácora y solo un super-admin puede cambiarlo.
 */
class ConfiguracionFacturacionTest extends PruebaDeConfiguracionAdmin
{
    private const INSTRUCCIONES = "Banco Industrial\nCuenta monetaria 123-456789-0\nA nombre de Crokis, S. A.\n\nMandá el comprobante a pagos@crokis.com";

    private function ajuste(string $clave): mixed
    {
        return app(Ajustes::class)->get($clave);
    }

    // --- Lo que muestra ------------------------------------------------------------------

    public function test_el_grupo_aparece_en_solo_lectura_con_la_leyenda_sembrada_y_lo_demas_vacio(): void
    {
        $this->pantalla(General::class)
            ->assertSee('Facturación y cobros')
            ->assertSee('no es una factura electrónica (FEL)')
            ->assertSet('editando', false)
            ->assertSet('razonSocial', '')
            ->assertSet('nit', '')
            ->assertSet('direccionFiscal', '')
            ->assertSet('instruccionesDePago', '')
            ->assertSet('leyendaDelComprobante', Ajustes::LEYENDA_POR_DEFECTO)
            ->assertSeeHtml('id="cf-razon"')
            ->assertSeeHtml('id="cf-nit"')
            ->assertSeeHtml('id="cf-direccion"')
            ->assertSeeHtml('id="cf-pago"')
            ->assertSeeHtml('id="cf-leyenda"')
            ->assertSeeHtml('readonly')
            ->assertDontSeeHtml('maxlength="600"')
            ->assertSee('Mientras esté vacío, los talleres ven «pedí los datos desde Ayuda».');
    }

    public function test_muestra_lo_guardado_y_el_contador_y_el_limite_solo_al_editar(): void
    {
        app(Ajustes::class)->escribir([
            Ajustes::RAZON_SOCIAL => 'Crokis, Sociedad Anónima',
            Ajustes::NIT => '2841902-6',
            Ajustes::DIRECCION_FISCAL => '7a avenida 12-34, zona 9, Ciudad de Guatemala',
            Ajustes::INSTRUCCIONES_DE_PAGO => self::INSTRUCCIONES,
        ]);

        $this->pantalla(General::class)
            ->assertSet('razonSocial', 'Crokis, Sociedad Anónima')
            ->assertSet('nit', '2841902-6')
            ->assertSet('direccionFiscal', '7a avenida 12-34, zona 9, Ciudad de Guatemala')
            ->assertSet('instruccionesDePago', self::INSTRUCCIONES)
            ->assertDontSeeHtml('maxlength="600"')
            ->call('editar')
            ->assertSeeHtml('maxlength="600"')
            ->assertSeeHtml('/ 600');
    }

    // --- Guardar -------------------------------------------------------------------------

    public function test_guardar_aplica_cada_dato_ordena_el_texto_y_deja_el_ultimo_valor_a_la_vista(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('razonSocial', '  Crokis, Sociedad Anónima ')
            ->set('nit', ' 2841902 - 6 ')
            ->set('direccionFiscal', ' 7a avenida 12-34, zona 9 ')
            ->set('instruccionesDePago', "  Banco Industrial  \r\nCuenta 123\r\n\r\n\r\n\r\nA nombre de Crokis \n ")
            ->set('leyendaDelComprobante', ' Comprobante de cobro. La factura se emite aparte. ')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', false)
            ->assertSet('nit', '2841902-6')
            ->assertSet('instruccionesDePago', "Banco Industrial\nCuenta 123\n\nA nombre de Crokis");

        $this->assertSame('Crokis, Sociedad Anónima', $this->ajuste(Ajustes::RAZON_SOCIAL));
        $this->assertSame('2841902-6', $this->ajuste(Ajustes::NIT));
        $this->assertSame('7a avenida 12-34, zona 9', $this->ajuste(Ajustes::DIRECCION_FISCAL));
        $this->assertSame("Banco Industrial\nCuenta 123\n\nA nombre de Crokis", $this->ajuste(Ajustes::INSTRUCCIONES_DE_PAGO));
        $this->assertSame('Comprobante de cobro. La factura se emite aparte.', $this->ajuste(Ajustes::LEYENDA_DEL_COMPROBANTE));
    }

    public function test_el_nit_acepta_el_digito_k_con_o_sin_guion_y_se_guarda_en_mayusculas(): void
    {
        $pantalla = $this->pantalla(General::class)->call('editar');

        foreach (['1234567-k' => '1234567-K', '12345678' => '12345678', '5-0' => '5-0'] as $escrito => $guardado) {
            $pantalla->set('nit', $escrito)->call('guardar')->assertHasNoErrors();
            $this->assertSame($guardado, $this->ajuste(Ajustes::NIT));
            $pantalla->call('editar');
        }
    }

    public function test_guardar_vacia_los_datos_opcionales_y_la_pantalla_vuelve_al_texto_de_ayuda(): void
    {
        app(Ajustes::class)->escribir([Ajustes::RAZON_SOCIAL => 'Crokis, S. A.', Ajustes::INSTRUCCIONES_DE_PAGO => 'Banco Industrial']);

        $this->pantalla(General::class)
            ->call('editar')
            ->set('razonSocial', '')
            ->set('instruccionesDePago', "  \n ")
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertNull($this->ajuste(Ajustes::RAZON_SOCIAL));
        $this->assertNull($this->ajuste(Ajustes::INSTRUCCIONES_DE_PAGO));
    }

    public function test_cada_grupo_deja_su_propia_entrada_y_lo_largo_no_se_guarda_en_la_bitacora(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('nombre', 'Crokis Pro')
            ->set('razonSocial', 'Crokis, S. A.')
            ->set('nit', '2841902-6')
            ->set('direccionFiscal', '7a avenida 12-34, zona 9')
            ->set('instruccionesDePago', self::INSTRUCCIONES)
            ->call('guardar');

        $general = $this->bitacora('configuracion.general')->sole();
        $this->assertSame('Cambió: nombre de la plataforma.', $general->detalle);

        $registro = $this->bitacora('configuracion.facturacion')->sole();

        $this->assertSame('interno', $registro->categoria);
        $this->assertSame($this->admin->getKey(), $registro->usuario_id);
        $this->assertSame('Cambió los datos de facturación y cobros de la plataforma', $registro->descripcion);
        $this->assertSame('Cambió: razón social, NIT, dirección fiscal, instrucciones de pago.', $registro->detalle);
        $this->assertSame(['razon_social', 'nit', 'direccion_fiscal', 'instrucciones_de_pago'], $registro->datos['campos']);
        // La razón social y el NIT son datos cortos que sí interesa ver; la dirección y las instrucciones, no.
        $this->assertEquals(['razon_social' => 'Crokis, S. A.', 'nit' => '2841902-6'], $registro->datos['despues']);
        $this->assertSame([], $registro->datos['antes']);
        $this->assertStringNotContainsString('Cuenta monetaria', json_encode($registro->datos, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('7a avenida', json_encode($registro->datos, JSON_UNESCAPED_UNICODE));
    }

    public function test_si_solo_cambia_la_facturacion_no_hay_entrada_de_general_y_al_reves(): void
    {
        $this->pantalla(General::class)->call('editar')->set('instruccionesDePago', 'Banco Industrial')->call('guardar');

        $this->assertCount(0, $this->bitacora('configuracion.general'));
        $this->assertSame('Cambió: instrucciones de pago.', $this->bitacora('configuracion.facturacion')->sole()->detalle);

        $this->pantalla(General::class)->call('editar')->set('nombre', 'Crokis Pro')->call('guardar');

        $this->assertCount(1, $this->bitacora('configuracion.general'));
        $this->assertCount(1, $this->bitacora('configuracion.facturacion'));
    }

    public function test_guardar_sin_cambios_no_deja_bitacora_ni_cuenta_la_leyenda_sembrada_como_cambio(): void
    {
        $this->pantalla(General::class)->call('editar')->call('guardar')->assertSet('editando', false);

        $this->assertCount(0, $this->bitacora('configuracion.facturacion'));
        $this->assertCount(0, $this->bitacora('configuracion.general'));

        // Sin la leyenda sembrada la pantalla muestra la de siempre y guardarla tal cual tampoco es un cambio.
        Ajuste::query()->whereKey(Ajustes::LEYENDA_DEL_COMPROBANTE)->delete();
        app(Ajustes::class)->escribir([]);
        Cache::flush();

        $this->pantalla(General::class)->assertSet('leyendaDelComprobante', Ajustes::LEYENDA_POR_DEFECTO)->call('editar')->call('guardar');

        $this->assertCount(0, $this->bitacora('configuracion.facturacion'));
    }

    public function test_cambiar_la_leyenda_se_anota_sin_guardar_su_texto_y_la_cache_se_invalida(): void
    {
        $this->assertSame(Ajustes::LEYENDA_POR_DEFECTO, $this->ajuste(Ajustes::LEYENDA_DEL_COMPROBANTE));

        $this->pantalla(General::class)->call('editar')->set('leyendaDelComprobante', 'No es factura. La factura FEL llega por correo.')->call('guardar');

        // Leída por el servicio de siempre, con la caché ya vacía: sale el valor nuevo.
        $this->assertSame('No es factura. La factura FEL llega por correo.', $this->ajuste(Ajustes::LEYENDA_DEL_COMPROBANTE));

        $registro = $this->bitacora('configuracion.facturacion')->sole();
        $this->assertSame('Cambió: leyenda del comprobante.', $registro->detalle);
        $this->assertSame([], $registro->datos['despues']);
    }

    public function test_cancelar_descarta_lo_escrito_en_el_grupo(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('razonSocial', 'Otra, S. A.')
            ->set('instruccionesDePago', 'Banco X')
            ->set('leyendaDelComprobante', 'Otra leyenda')
            ->call('cancelar')
            ->assertSet('editando', false)
            ->assertSet('razonSocial', '')
            ->assertSet('instruccionesDePago', '')
            ->assertSet('leyendaDelComprobante', Ajustes::LEYENDA_POR_DEFECTO);

        $this->assertNull($this->ajuste(Ajustes::RAZON_SOCIAL));
    }

    public function test_sin_editar_no_se_guarda_nada_del_grupo(): void
    {
        $this->pantalla(General::class)->set('instruccionesDePago', 'Colado')->call('guardar');

        $this->assertNull($this->ajuste(Ajustes::INSTRUCCIONES_DE_PAGO));
        $this->assertCount(0, $this->bitacora('configuracion.facturacion'));
    }

    public function test_resembrar_el_catalogo_no_pisa_la_leyenda_editada(): void
    {
        $this->pantalla(General::class)->call('editar')->set('leyendaDelComprobante', 'Mi propia leyenda')->call('guardar');

        $this->seed(CatalogosSeeder::class);
        Cache::flush();

        $this->assertSame('Mi propia leyenda', $this->ajuste(Ajustes::LEYENDA_DEL_COMPROBANTE));
    }

    // --- Validaciones --------------------------------------------------------------------

    public function test_valida_el_largo_de_cada_texto_y_no_guarda_nada_si_alguno_falla(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('nombre', 'Crokis Pro')
            ->set('razonSocial', str_repeat('a', 121))
            ->set('direccionFiscal', str_repeat('b', 201))
            ->set('instruccionesDePago', str_repeat('c', 601))
            ->set('leyendaDelComprobante', str_repeat('d', 201))
            ->call('guardar')
            ->assertHasErrors(['razonSocial' => 'max', 'direccionFiscal' => 'max', 'instruccionesDePago' => 'max', 'leyendaDelComprobante' => 'max'])
            ->assertSee('La razón social no puede tener más de 120 caracteres.')
            ->assertSee('La dirección fiscal no puede tener más de 200 caracteres.')
            ->assertSee('Las instrucciones de pago no pueden tener más de 600 caracteres.')
            ->assertSee('La leyenda no puede tener más de 200 caracteres.')
            ->assertSee('Revisá los campos marcados')
            ->assertSet('editando', true);

        // Ni siquiera lo válido de otro grupo se guarda a medias.
        $this->assertSame('Crokis', $this->ajuste(Ajustes::NOMBRE_PLATAFORMA));
        $this->assertCount(0, $this->bitacora('configuracion.facturacion'));
        $this->assertCount(0, $this->bitacora('configuracion.general'));
    }

    public function test_el_largo_maximo_exacto_si_se_guarda(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('razonSocial', str_repeat('a', 120))
            ->set('direccionFiscal', str_repeat('b', 200))
            ->set('instruccionesDePago', str_repeat('c', 600))
            ->set('leyendaDelComprobante', str_repeat('d', 200))
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(600, mb_strlen((string) $this->ajuste(Ajustes::INSTRUCCIONES_DE_PAGO)));
    }

    public function test_la_leyenda_no_puede_quedar_vacia(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('leyendaDelComprobante', '   ')
            ->call('guardar')
            ->assertHasErrors(['leyendaDelComprobante' => 'required'])
            ->assertSee('La leyenda no puede quedar vacía');

        $this->assertSame(Ajustes::LEYENDA_POR_DEFECTO, $this->ajuste(Ajustes::LEYENDA_DEL_COMPROBANTE));
    }

    public function test_el_nit_tiene_que_ser_un_nit(): void
    {
        $pantalla = $this->pantalla(General::class)->call('editar');

        foreach (['CF', 'abc', '12-', '1234567890-1', '123-45-6', '12 34 56 7-8 9 0'] as $malo) {
            $pantalla->set('nit', $malo)->call('guardar')->assertHasErrors(['nit' => 'regex'])->assertSee('El NIT se escribe con números y un dígito final');
        }

        $this->assertNull($this->ajuste(Ajustes::NIT));
    }

    public function test_los_caracteres_de_control_no_se_guardan(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('razonSocial', "Crokis\nS. A.")
            ->set('direccionFiscal', "Zona 9\x07")
            ->set('instruccionesDePago', "Banco\x00Industrial")
            ->set('leyendaDelComprobante', "Una\nleyenda")
            ->call('guardar')
            ->assertHasErrors(['razonSocial' => 'regex', 'direccionFiscal' => 'regex', 'instruccionesDePago' => 'regex', 'leyendaDelComprobante' => 'regex']);

        // Los saltos de línea sí valen donde el campo es de varias líneas.
        $this->pantalla(General::class)->call('editar')->set('instruccionesDePago', "Banco\nCuenta")->call('guardar')->assertHasNoErrors();
    }

    // --- Texto plano ---------------------------------------------------------------------

    public function test_un_texto_con_html_se_guarda_tal_cual_como_texto_y_se_escapa_donde_se_muestra(): void
    {
        $malo = '<script>alert(1)</script><b>negrita</b>';

        $this->pantalla(General::class)
            ->call('editar')
            ->set('razonSocial', $malo)
            ->set('instruccionesDePago', $malo)
            ->call('guardar')
            ->assertHasNoErrors();

        // No se «limpia» ni se interpreta: es texto. Las pantallas que lo muestran lo escapan (ver InstruccionesDePagoTest).
        $this->assertSame($malo, $this->ajuste(Ajustes::INSTRUCCIONES_DE_PAGO));
        $this->assertSame($malo, $this->ajuste(Ajustes::RAZON_SOCIAL));
    }

    // --- Quién puede ---------------------------------------------------------------------

    public function test_quien_solo_puede_ver_lo_ve_sin_poder_editarlo_ni_guardarlo(): void
    {
        app(Ajustes::class)->escribir([Ajustes::INSTRUCCIONES_DE_PAGO => 'Banco Industrial']);
        $this->darPermisosASoporte('admin.configuracion.ver');
        $soloVe = $this->crearInterno(ClaveRol::Soporte);

        $this->pantalla(General::class, $soloVe)
            ->assertOk()
            ->assertSee('Facturación y cobros')
            ->assertSet('instruccionesDePago', 'Banco Industrial')
            ->assertDontSeeHtml('wire:click="editar"')
            ->call('editar')->assertForbidden();

        $this->pantalla(General::class, $soloVe)->set('instruccionesDePago', 'Colado')->call('guardar')->assertForbidden();

        $this->assertSame('Banco Industrial', $this->ajuste(Ajustes::INSTRUCCIONES_DE_PAGO));
        $this->assertCount(0, $this->bitacora('configuracion.facturacion'));
    }

    public function test_soporte_sin_permisos_recibe_403_y_el_super_admin_si_edita(): void
    {
        $this->entrarComo($this->crearInterno(ClaveRol::Soporte))->get('/admin/configuracion/general')->assertForbidden();

        $this->entrarComo($this->admin)->get('/admin/configuracion/general')->assertOk();

        $this->pantalla(General::class)->assertSeeHtml('wire:click="editar"')->call('editar')->assertSet('editando', true);
    }

    // --- Búsqueda ------------------------------------------------------------------------

    public function test_la_busqueda_encuentra_los_datos_de_facturacion_y_oculta_el_resto(): void
    {
        $this->pantalla(General::class)
            ->set('busqueda', 'nit')
            ->assertSee('Facturación y cobros')->assertSeeHtml('id="cf-nit"')
            ->assertDontSee('Datos de Crokis')->assertDontSee('Nombre de la plataforma')->assertDontSee('Ningún ajuste coincide')
            ->set('busqueda', 'comprobante')
            ->assertSeeHtml('id="cf-leyenda"')->assertDontSeeHtml('id="cf-nit"')
            ->set('busqueda', 'cobros')
            ->assertSeeHtml('id="cf-razon"')->assertSeeHtml('id="cf-pago"')
            ->set('busqueda', 'teléfono')
            ->assertSee('Datos de Crokis')->assertDontSee('Facturación y cobros')
            ->set('busqueda', 'zzz')
            ->assertSee('Ningún ajuste coincide')->assertDontSee('Facturación y cobros')
            ->set('busqueda', '')
            ->assertSee('Datos de Crokis')->assertSee('Facturación y cobros');
    }
}
