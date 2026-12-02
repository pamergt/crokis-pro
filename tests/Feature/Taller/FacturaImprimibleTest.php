<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Configuracion\Plan as SeccionPlan;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Services\Acceso\GestorSesiones;
use App\Services\Plataforma\Configuracion\Ajustes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Feature\AdminPlanes\PruebaDePlanes;

/**
 * El comprobante de cobro de la suscripción como página para imprimir o guardar como
 * PDF (`GET /configuracion/plan/facturas/{uuid}`): lo que dice (no es una factura
 * electrónica y no se hace pasar por una), quién lo puede ver, que solo sea de su
 * taller y el enlace «Descargar» del historial de Plan.
 */
class FacturaImprimibleTest extends PruebaDePlanes
{
    private Plan $pro;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->gratis();
        $this->pro = $this->pro();
        $this->taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $this->taller->forceFill([
            'nit' => '1234567-8', 'direccion' => '5a avenida 10-22 zona 1', 'municipio_zona' => 'Quetzaltenango', 'departamento' => 'Quetzaltenango',
            'correo' => 'hola@bordadosxela.gt', 'telefono' => '7777 1234',
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function factura(?Taller $taller = null, array $atributos = []): Factura
    {
        $taller ??= $this->taller;

        $factura = Factura::query()->create([
            'taller_id' => $taller->getKey(),
            'fecha' => '2026-12-03',
            'concepto' => 'Crokis Pro · Taller — renovación del plan mensual',
            'nit' => $taller->nit,
            'subtotal_centavos' => 34_900,
            'iva_centavos' => 4_188,
            'total_centavos' => 39_088,
            'estado' => 'pendiente',
            ...$atributos,
        ]);

        return $factura->refresh();
    }

    private function ver(Factura $factura, ?Taller $taller = null): TestResponse
    {
        $taller ??= $this->taller;

        return $this->entrarComo($this->duenoDe($taller), $taller)->get('/configuracion/plan/facturas/'.$factura->uuid);
    }

    // --- Lo que dice -------------------------------------------------------------------

    public function test_el_comprobante_muestra_referencia_estado_concepto_montos_emisor_y_receptor(): void
    {
        $factura = $this->factura(atributos: ['periodo_inicia_el' => '2026-12-03', 'periodo_termina_el' => '2027-01-02']);

        $this->ver($factura)
            ->assertOk()
            ->assertSee('Comprobante de cobro')
            ->assertSee('Referencia')
            ->assertSee($factura->numeroImpreso())
            ->assertDontSee('Factura '.$factura->numeroImpreso())
            ->assertSee('Pendiente')
            ->assertSee('3 de diciembre de 2026')
            ->assertSee('Del 3 de diciembre de 2026 al 2 de enero de 2027')
            ->assertSee('Crokis Pro · Taller — renovación del plan mensual')
            ->assertSeeInOrder(['Subtotal', 'Q 349.00', 'IVA 12 %', 'Q 41.88', 'Total', 'Q 390.88'])
            ->assertDontSee('Precio de lista')
            ->assertSee('Cobrado a')
            ->assertDontSee('Facturada a')
            ->assertSee('Bordados Xela')
            ->assertSee('NIT 1234567-8')
            ->assertSee('5a avenida 10-22 zona 1')
            ->assertSee('Quetzaltenango, Quetzaltenango')
            ->assertSee('hola@bordadosxela.gt')
            ->assertSee('Tel. 7777 1234')
            ->assertSee('Emite')
            ->assertSee('Imprimir o guardar como PDF')
            ->assertDontSee('Anulada')
            ->assertDontSee('Pagada el');
    }

    public function test_el_boton_de_imprimir_usa_alpine_y_no_un_script_suelto_y_la_hoja_tiene_estilos_de_impresion(): void
    {
        $html = $this->ver($this->factura())->assertOk()->getContent();

        $this->assertStringContainsString('x-on:click="window.print()"', $html);
        // Lo que no es de la hoja (la barra de acciones) no sale al imprimir.
        $this->assertStringContainsString('print:hidden', $html);
        $this->assertStringContainsString('print:border-0', $html);
        // Ningún script en línea sin nonce: solo los de Livewire y Vite, que llevan nonce.
        preg_match_all('/<script(?![^>]*nonce=)[^>]*>(?!<\/script>)/i', $html, $sinNonce);
        $this->assertSame([], $sinNonce[0]);
    }

    public function test_con_cupon_muestra_el_precio_de_lista_y_el_descuento(): void
    {
        $factura = $this->factura(atributos: [
            'subtotal_centavos' => 17_450, 'iva_centavos' => 2_094, 'total_centavos' => 19_544, 'descuento_centavos' => 17_450, 'cupon_codigo' => 'MITAD',
        ]);

        $this->ver($factura)
            ->assertOk()
            ->assertSeeInOrder(['Precio de lista', 'Q 349.00', 'Descuento del cupón MITAD', '− Q 174.50', 'Subtotal', 'Q 174.50', 'IVA 12 %', 'Q 20.94', 'Total', 'Q 195.44']);
    }

    public function test_una_factura_pagada_dice_cuando_se_pago(): void
    {
        $factura = $this->factura(atributos: ['estado' => 'pagada', 'pagada_at' => '2026-12-05 16:30:00']);

        $this->ver($factura)->assertOk()->assertSee('Pagada')->assertSee('Pagada el')->assertSee('5 de diciembre de 2026');
    }

    public function test_una_factura_anulada_se_ve_marcada(): void
    {
        $factura = $this->factura(atributos: ['estado' => 'anulada']);

        $this->ver($factura)
            ->assertOk()
            ->assertSee('Anulada')
            ->assertSee('Este comprobante está anulado: no hay nada que pagar por él.')
            ->assertDontSee('Cómo pagar');
    }

    public function test_no_inventa_datos_el_emisor_sale_de_los_ajustes_y_el_receptor_del_perfil(): void
    {
        $this->taller->forceFill(['nit' => null, 'direccion' => null, 'municipio_zona' => null, 'departamento' => null, 'correo' => null, 'telefono' => null])->save();
        $factura = $this->factura(atributos: ['nit' => null]);

        $this->ver($factura)
            ->assertOk()
            ->assertDontSee('NIT')
            ->assertDontSee('Tel.')
            ->assertSee(config('app.name'));

        app(Ajustes::class)->escribir([Ajustes::NOMBRE_PLATAFORMA => 'Crokis', Ajustes::CORREO_GENERAL => 'hola@crokis.com', Ajustes::TELEFONO_SOPORTE => '2222 3333']);
        Cache::flush();

        $this->ver($factura)->assertSee('Crokis')->assertSee('hola@crokis.com')->assertSee('Tel. 2222 3333')->assertDontSee('NIT');
    }

    public function test_el_titulo_ya_no_dice_factura_y_al_pie_va_la_leyenda_de_que_no_es_una_factura_electronica(): void
    {
        $factura = $this->factura();

        $html = $this->ver($factura)->assertOk()->getContent();

        $this->assertStringContainsString('<title>Comprobante de cobro '.$factura->numeroImpreso().' ·', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>Comprobante de cobro</h1>#u', $html);
        $this->assertDoesNotMatchRegularExpression('#<h1[^>]*>\s*Factura#u', $html);

        // Sin ajuste (la prueba no siembra los catálogos) vale la leyenda de siempre.
        $this->ver($factura)->assertSee('Comprobante de cobro. No es una factura electrónica (FEL); la factura se emite por separado.');

        // Y la que el equipo de Crokis escribió, si la cambió.
        app(Ajustes::class)->escribir([Ajustes::LEYENDA_DEL_COMPROBANTE => 'Esto no es una factura FEL <b>todavía</b>.']);

        $this->ver($factura)
            ->assertSee('Esto no es una factura FEL &lt;b&gt;todavía&lt;/b&gt;.', false)
            ->assertDontSee('Comprobante de cobro. No es una factura electrónica (FEL)');
    }

    public function test_el_emisor_muestra_razon_social_nit_y_direccion_fiscal_si_existen(): void
    {
        app(Ajustes::class)->escribir([
            Ajustes::NOMBRE_PLATAFORMA => 'Crokis',
            Ajustes::RAZON_SOCIAL => 'Crokis, Sociedad Anónima',
            Ajustes::NIT => '2841902-6',
            Ajustes::DIRECCION_FISCAL => '7a avenida 12-34, zona 9, Ciudad de Guatemala',
        ]);

        $this->ver($this->factura())
            ->assertOk()
            ->assertSeeInOrder(['Emite', 'Crokis, Sociedad Anónima', 'NIT 2841902-6', '7a avenida 12-34, zona 9, Ciudad de Guatemala', 'Cobrado a', 'Bordados Xela']);
    }

    public function test_sin_datos_del_emisor_no_se_inventan_y_se_ve_el_nombre_de_la_plataforma(): void
    {
        app(Ajustes::class)->escribir([Ajustes::NOMBRE_PLATAFORMA => 'Crokis']);

        $html = $this->ver($this->factura(atributos: ['nit' => null]))->assertOk()->getContent();
        $emisor = (string) substr($html, (int) strpos($html, 'id="factura-emisor"'), (int) strpos($html, 'id="factura-receptor"') - (int) strpos($html, 'id="factura-emisor"'));

        $this->assertStringContainsString('Crokis', $emisor);
        $this->assertStringNotContainsString('NIT', $emisor);
        $this->assertStringNotContainsString('Sociedad', $emisor);
    }

    public function test_un_dato_del_emisor_con_html_sale_como_texto(): void
    {
        app(Ajustes::class)->escribir([
            Ajustes::RAZON_SOCIAL => '<script>alert(1)</script> S. A.',
            Ajustes::DIRECCION_FISCAL => '<img src=x onerror=alert(1)>',
        ]);

        $this->ver($this->factura())
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; S. A.', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<script>alert(1)', false)
            ->assertDontSee('<img src=x', false);
    }

    // --- Cómo pagar ----------------------------------------------------------------------

    public function test_un_comprobante_pendiente_trae_las_instrucciones_de_pago_con_sus_saltos_de_linea(): void
    {
        app(Ajustes::class)->escribir([Ajustes::INSTRUCCIONES_DE_PAGO => "Banco Industrial\nCuenta monetaria 123-456789-0\nA nombre de Crokis, S. A."]);

        $html = $this->ver($this->factura())->assertOk()->assertSee('Cómo pagar')->getContent();

        $this->assertStringContainsString('whitespace-pre-line">Banco Industrial'."\n".'Cuenta monetaria 123-456789-0'."\n".'A nombre de Crokis, S. A.</p>', $html);
    }

    public function test_las_instrucciones_con_html_se_escapan(): void
    {
        app(Ajustes::class)->escribir([Ajustes::INSTRUCCIONES_DE_PAGO => "<script>alert('x')</script>\n<b>Banco</b>"]);

        $this->ver($this->factura())
            ->assertOk()
            ->assertDontSee('<script>alert', false)
            ->assertDontSee('<b>Banco</b>', false)
            ->assertSee('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', false)
            ->assertSee('&lt;b&gt;Banco&lt;/b&gt;', false);
    }

    public function test_sin_instrucciones_escritas_el_comprobante_pendiente_no_dibuja_el_bloque(): void
    {
        $this->ver($this->factura())->assertOk()->assertDontSee('Cómo pagar');

        app(Ajustes::class)->escribir([Ajustes::INSTRUCCIONES_DE_PAGO => "  \n "]);

        $this->ver($this->factura())->assertOk()->assertDontSee('Cómo pagar');
    }

    public function test_un_comprobante_pagado_o_anulado_no_trae_las_instrucciones(): void
    {
        app(Ajustes::class)->escribir([Ajustes::INSTRUCCIONES_DE_PAGO => 'Banco Industrial']);

        $this->ver($this->factura(atributos: ['estado' => 'pagada', 'pagada_at' => '2026-12-05 16:30:00']))->assertOk()->assertDontSee('Cómo pagar')->assertDontSee('Banco Industrial');
        $this->ver($this->factura(atributos: ['estado' => 'anulada']))->assertOk()->assertDontSee('Cómo pagar')->assertDontSee('Banco Industrial');
        $this->ver($this->factura())->assertOk()->assertSee('Cómo pagar')->assertSee('Banco Industrial');
    }

    public function test_una_factura_vieja_sin_periodo_no_muestra_el_periodo(): void
    {
        $this->ver($this->factura())->assertOk()->assertDontSee('Periodo que cubre');
    }

    // --- Quién la ve -------------------------------------------------------------------

    public function test_solo_quien_ve_la_facturacion_la_abre(): void
    {
        $factura = $this->factura();

        foreach ([ClaveRol::Gerente, ClaveRol::Ventas, ClaveRol::Operario] as $rol) {
            $persona = $this->crearMiembro($this->taller, $rol);

            $this->entrarComo($persona, $this->taller)->get('/configuracion/plan/facturas/'.$factura->uuid)->assertForbidden();
        }

        $this->ver($factura)->assertOk();
    }

    public function test_sin_sesion_pide_ingresar(): void
    {
        $this->get('/configuracion/plan/facturas/'.$this->factura()->uuid)->assertRedirect(route('acceso.ingresar'));
    }

    public function test_la_factura_de_otro_taller_no_existe_para_quien_la_pide(): void
    {
        $ajena = $this->tallerConDueno('Serigrafía La Ceiba', $this->pro);
        $deAjena = $this->factura($ajena);

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/configuracion/plan/facturas/'.$deAjena->uuid)
            ->assertNotFound();

        // Ni por el id numérico, ni por un uuid inventado, ni por cualquier otro texto.
        $this->get('/configuracion/plan/facturas/'.$deAjena->getKey())->assertNotFound();
        $this->get('/configuracion/plan/facturas/'.fake()->uuid())->assertNotFound();
        $this->get('/configuracion/plan/facturas/no-es-una-factura')->assertNotFound();

        // La suya sí.
        $this->ver($this->factura())->assertOk();
        // Y el otro taller ve la suya.
        $this->ver($deAjena, $ajena)->assertOk()->assertSee('Serigrafía La Ceiba');
    }

    public function test_quien_del_equipo_de_crokis_entra_como_el_taller_puede_ver_la_factura(): void
    {
        // Es lectura: lo que ve el Dueño lo ve quien le da soporte.
        $factura = $this->factura();
        app(GestorSesiones::class)->emitirImpersonacion($this->duenoDe($this->taller), $this->crearInterno(ClaveRol::Soporte), $this->taller->getKey(), 'Ayudar con una factura', request(), 60);
        $cookie = collect(Cookie::getQueuedCookies())->first(fn ($cookie): bool => $cookie->getName() === 'crokis_sesion');
        $this->app['auth']->forgetGuards();

        $this->withCookie('crokis_sesion', $cookie->getValue())->get('/configuracion/plan/facturas/'.$factura->uuid)
            ->assertOk()
            ->assertSee('Comprobante de cobro')
            ->assertSee($factura->numeroImpreso());
    }

    // --- Historial de Plan -------------------------------------------------------------

    public function test_el_historial_enlaza_cada_factura_a_su_pagina_y_ya_no_esta_deshabilitado(): void
    {
        $uno = $this->factura(atributos: ['estado' => 'pagada', 'fecha' => '2026-11-03']);
        $dos = $this->factura(atributos: ['estado' => 'anulada']);
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        $pantalla = Livewire::test(SeccionPlan::class)->assertOk();

        foreach ([$uno, $dos] as $factura) {
            $pantalla->assertSeeHtml('href="'.route('taller.facturas.mostrar', $factura->uuid).'"')
                ->assertSeeHtml('aria-label="Descargar la factura '.$factura->numeroImpreso().'"');
        }

        $pantalla->assertSee('Descargar')->assertDontSee('Todavía no se pueden descargar')->assertSee('Anulada');
    }

    public function test_el_historial_solo_enlaza_las_facturas_del_taller(): void
    {
        $ajena = $this->factura($this->tallerConDueno('Serigrafía La Ceiba', $this->pro));
        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::test(SeccionPlan::class)->assertDontSeeHtml($ajena->uuid)->assertSee('Sin facturas todavía');
    }
}
