<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Configuracion\Plan as SeccionPlan;
use App\Models\Comunicacion\Notificacion;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Notifications\Plataforma\AvisoDeCobro;
use App\Services\Plataforma\Configuracion\Ajustes;
use App\Services\Plataforma\Planes\InstruccionesDePago;
use App\Services\Plataforma\Planes\MoraDelTaller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\AdminPlanes\PruebaDePlanes;

/**
 * Las instrucciones de pago de Crokis (Configuración → General → «Facturación y cobros») donde
 * el taller las necesita: el aviso «Solicitud en revisión», el aviso de pago vencido, la
 * pantalla «Tenés un pago pendiente» y el correo del cobro. Sin instrucciones escritas, cada
 * lugar conserva el texto de siempre. Es texto plano: se escapa y nunca llega como HTML.
 * El comprobante imprimible lo prueba FacturaImprimibleTest.
 */
class InstruccionesDePagoTest extends PruebaDePlanes
{
    private const INSTRUCCIONES = "Banco Industrial\nCuenta monetaria 123-456789-0\nA nombre de Crokis, S. A.";

    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gratis();
        $this->pro = $this->pro();
        $this->en('2026-12-03 10:00:00');
    }

    private function en(string $momento): void
    {
        Carbon::setTestNow(Carbon::parse($momento, 'America/Guatemala'));
        app(MoraDelTaller::class)->olvidar();
    }

    private function escribir(?string $instrucciones): void
    {
        app(Ajustes::class)->escribir([Ajustes::INSTRUCCIONES_DE_PAGO => $instrucciones ?? '']);
    }

    /**
     * Un taller en Pro con el pago de renovación pendiente desde el 1 de diciembre de 2026.
     *
     * @return array{0: Taller, 1: Usuario}
     */
    private function tallerEnMora(): array
    {
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $taller->suscripcionVigente()->update(['estado' => 'pendiente', 'proximo_cobro_el' => '2026-12-01']);

        return [$taller->refresh(), $this->duenoDe($taller)];
    }

    // --- El servicio ---------------------------------------------------------------------

    public function test_el_servicio_da_el_texto_recortado_o_nulo_y_sus_lineas(): void
    {
        $instrucciones = app(InstruccionesDePago::class);

        $this->assertNull($instrucciones->texto());
        $this->assertSame([], $instrucciones->lineas());

        $this->escribir("  \n ");
        $this->assertNull($instrucciones->texto());

        $this->escribir("Banco Industrial\n Cuenta 123 \n\n\nMandá el comprobante a pagos@crokis.com\n");
        $this->assertSame("Banco Industrial\n Cuenta 123 \n\n\nMandá el comprobante a pagos@crokis.com", $instrucciones->texto());
        $this->assertSame(['Banco Industrial', 'Cuenta 123', 'Mandá el comprobante a pagos@crokis.com'], $instrucciones->lineas());
    }

    // --- «Solicitud en revisión» de Configuración → Plan ---------------------------------

    private function pedirElCambio(): Testable
    {
        $taller = $this->tallerConDueno('Bordados Xela');
        $this->trabajarEn($taller, $this->duenoDe($taller));

        return Livewire::test(SeccionPlan::class)->call('abrirCambio')->call('confirmarCambio')->assertSee('Solicitud en revisión');
    }

    public function test_la_solicitud_en_revision_muestra_las_instrucciones_con_sus_saltos_de_linea(): void
    {
        $this->escribir(self::INSTRUCCIONES);

        $this->pedirElCambio()
            ->assertSee('Para pagar, seguí estas instrucciones:')
            ->assertSeeHtml('whitespace-pre-line">Banco Industrial'."\n".'Cuenta monetaria 123-456789-0'."\n".'A nombre de Crokis, S. A.</p>')
            ->assertDontSee('escribinos desde');
    }

    public function test_un_cobro_de_renovacion_pendiente_muestra_en_plan_como_pagar(): void
    {
        $this->escribir(self::INSTRUCCIONES);
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);

        Livewire::test(SeccionPlan::class)
            ->assertSee('Tenés un pago pendiente')
            ->assertSeeHtml('whitespace-pre-line">Banco Industrial'."\n".'Cuenta monetaria 123-456789-0'."\n".'A nombre de Crokis, S. A.</p>');
    }

    public function test_un_cobro_pendiente_sin_instrucciones_manda_a_ayuda_y_uno_al_dia_no_muestra_nada(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->trabajarEn($taller, $dueno);

        Livewire::test(SeccionPlan::class)->assertSee('Tenés un pago pendiente')->assertSee('escribinos desde');

        $taller->suscripcionVigente()->update(['estado' => 'al_dia']);

        Livewire::test(SeccionPlan::class)->assertDontSee('Tenés un pago pendiente');
    }

    public function test_la_solicitud_en_revision_sin_instrucciones_conserva_el_texto_de_ayuda(): void
    {
        $this->pedirElCambio()
            ->assertSee('Si necesitás los datos para pagar, escribinos desde')
            ->assertSeeHtml('href="'.route('taller.ayuda').'"')
            ->assertDontSee('Para pagar, seguí estas instrucciones:');
    }

    public function test_la_solicitud_en_revision_con_instrucciones_en_blanco_tambien_conserva_el_texto_de_ayuda(): void
    {
        $this->escribir("  \n ");

        $this->pedirElCambio()->assertSee('escribinos desde')->assertDontSee('Para pagar, seguí estas instrucciones:');
    }

    public function test_la_solicitud_en_revision_escapa_las_instrucciones(): void
    {
        $this->escribir("<script>alert('x')</script>\n<b>Banco</b>");

        $this->pedirElCambio()
            ->assertDontSeeHtml('<script>alert')
            ->assertDontSeeHtml('<b>Banco</b>')
            ->assertSeeHtml('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;')
            ->assertSeeHtml('&lt;b&gt;Banco&lt;/b&gt;');
    }

    // --- Aviso de gracia y de solo lectura -----------------------------------------------

    public function test_el_aviso_de_pago_vencido_trae_como_pagar_plegado_para_quien_ve_la_facturacion(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->escribir(self::INSTRUCCIONES);

        $html = $this->entrarComo($dueno, $taller)->get('/pedidos')
            ->assertOk()
            ->assertSee('Tu pago de Crokis Pro · Taller venció el 1 de diciembre de 2026.')
            ->assertSee('Cómo pagar')
            ->getContent();

        $this->assertStringContainsString('<details', $html);
        $this->assertStringContainsString('whitespace-pre-line">Banco Industrial'."\n".'Cuenta monetaria 123-456789-0'."\n".'A nombre de Crokis, S. A.</p>', $html);
    }

    public function test_el_aviso_de_pago_vencido_sin_instrucciones_queda_como_estaba(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();

        $this->entrarComo($dueno, $taller)->get('/pedidos')
            ->assertOk()
            ->assertSee('Tu pago de Crokis Pro · Taller venció el 1 de diciembre de 2026.')
            ->assertSee('Ver mi plan')
            ->assertDontSee('Cómo pagar')
            ->assertDontSeeHtml('<details');
    }

    public function test_pasada_la_gracia_el_aviso_de_solo_lectura_trae_las_instrucciones_solo_para_quien_puede_regularizar(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);
        $this->escribir(self::INSTRUCCIONES);
        $this->en('2026-12-09 10:00:00');

        $this->entrarComo($dueno, $taller)->get('/pedidos')
            ->assertOk()
            ->assertSee('Tu taller está en solo lectura: regularizalo para volver a editar.')
            ->assertSee('Cómo pagar')
            ->assertSee('Banco Industrial');

        // Quien no ve la facturación solo sabe que el taller está en solo lectura: los datos de pago no son suyos.
        $this->entrarComo($gerente, $taller)->get('/pedidos')
            ->assertOk()
            ->assertSee('Solo lectura.')
            ->assertDontSee('Cómo pagar')
            ->assertDontSee('Banco Industrial');
    }

    public function test_el_aviso_de_pago_vencido_escapa_las_instrucciones(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->escribir("<script>alert('x')</script>\n<b>Banco</b>");

        $this->entrarComo($dueno, $taller)->get('/pedidos')
            ->assertOk()
            ->assertDontSee('<script>alert', false)
            ->assertDontSee('<b>Banco</b>', false)
            ->assertSee('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', false)
            ->assertSee('&lt;b&gt;Banco&lt;/b&gt;', false);
    }

    // --- Pantalla «Tenés un pago pendiente» ----------------------------------------------

    public function test_la_pantalla_de_pago_pendiente_trae_las_instrucciones(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->escribir(self::INSTRUCCIONES);
        $this->en('2026-12-09 10:00:00');

        $html = $this->entrarComo($dueno, $taller)->get('/')
            ->assertOk()
            ->assertSee('Tenés un pago pendiente')
            ->assertSee('Regularizá tu suscripción para seguir usando Crokis.')
            ->assertSee('Cómo pagar')
            ->assertSee('Seguir consultando')
            ->getContent();

        $this->assertStringContainsString('whitespace-pre-line">Banco Industrial'."\n".'Cuenta monetaria 123-456789-0'."\n".'A nombre de Crokis, S. A.</span>', $html);
    }

    public function test_la_pantalla_de_pago_pendiente_sin_instrucciones_queda_como_estaba(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->en('2026-12-09 10:00:00');

        $this->entrarComo($dueno, $taller)->get('/')
            ->assertOk()
            ->assertSee('Tenés un pago pendiente')
            ->assertSee('Ver mi plan')
            ->assertDontSee('Cómo pagar');
    }

    public function test_la_pantalla_de_pago_pendiente_escapa_las_instrucciones(): void
    {
        [$taller, $dueno] = $this->tallerEnMora();
        $this->escribir("<img src=x onerror=alert(1)>\n<b>Banco</b>");
        $this->en('2026-12-09 10:00:00');

        $this->entrarComo($dueno, $taller)->get('/')
            ->assertOk()
            ->assertDontSee('<img src=x', false)
            ->assertDontSee('<b>Banco</b>', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertSee('&lt;b&gt;Banco&lt;/b&gt;', false);
    }

    // --- Correo del cobro ----------------------------------------------------------------

    private function correo(string $tipo, ?Taller $taller = null): string
    {
        $taller ??= $this->tallerConDueno('Bordados Xela', $this->pro);

        return (new AvisoDeCobro($tipo, $taller->getKey(), 'Ya está la factura CRK-000001.'))
            ->toMail($this->duenoDe($taller))
            ->render()
            ->toHtml();
    }

    public function test_el_correo_de_la_factura_y_el_del_pago_vencido_traen_las_instrucciones_en_vez_del_consejo_de_ayuda(): void
    {
        $this->escribir(self::INSTRUCCIONES."\n\nMandá el comprobante a pagos@crokis.com");

        foreach (['plan.factura_generada', 'plan.pago_vencido'] as $tipo) {
            $html = $this->correo($tipo);

            $this->assertStringContainsString('Cómo pagar:', $html, $tipo);
            $this->assertStringContainsString('Banco Industrial', $html, $tipo);
            $this->assertStringContainsString('Cuenta monetaria 123-456789-0', $html, $tipo);
            $this->assertStringContainsString('Mandá el comprobante a pagos@crokis.com', $html, $tipo);
            $this->assertStringNotContainsString('Pedí los datos para pagar desde Ayuda', $html, $tipo);
        }

        $this->assertStringContainsString('Crokis confirma tu pago y deja tu suscripción al día.', $this->correo('plan.factura_generada'));
        $this->assertStringContainsString('podés seguir consultando tu taller.', $this->correo('plan.pago_vencido'));
    }

    public function test_el_correo_sin_instrucciones_conserva_el_consejo_de_ayuda(): void
    {
        $this->assertStringContainsString('Pedí los datos para pagar desde Ayuda: Crokis confirma tu pago y deja tu suscripción al día.', $this->correo('plan.factura_generada'));
        $this->assertStringContainsString('Pedí los datos para pagar desde Ayuda. Mientras tanto, podés seguir consultando tu taller.', $this->correo('plan.pago_vencido'));
        $this->assertStringNotContainsString('Cómo pagar:', $this->correo('plan.factura_generada'));
    }

    public function test_el_aviso_previo_y_la_confirmacion_del_pago_no_llevan_instrucciones(): void
    {
        $this->escribir(self::INSTRUCCIONES);

        foreach (['plan.renovacion_proxima', 'plan.pago_confirmado'] as $tipo) {
            $html = $this->correo($tipo);

            $this->assertStringNotContainsString('Cómo pagar', $html, $tipo);
            $this->assertStringNotContainsString('Banco Industrial', $html, $tipo);
        }
    }

    public function test_el_correo_escapa_el_html_y_el_formato_de_las_instrucciones(): void
    {
        $this->escribir("<script>alert('x')</script>\n**Banco** [aquí](https://malo.example)\n![img](https://malo.example/a.png)");

        $html = $this->correo('plan.factura_generada');

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<strong>Banco', $html);
        $this->assertStringNotContainsString('href="https://malo.example"', $html);
        $this->assertStringNotContainsString('<img src="https://malo.example', $html);
        $this->assertStringContainsString('**Banco**', $html);
    }

    public function test_al_facturar_sale_el_correo_con_instrucciones_y_la_campana_sigue_corta(): void
    {
        Notification::fake();
        $this->escribir(self::INSTRUCCIONES);
        $taller = $this->tallerConDueno('Bordados Xela', $this->pro);
        $taller->suscripcionVigente()->update(['proximo_cobro_el' => '2026-12-03']);
        $dueno = $this->duenoDe($taller);

        $this->artisan('crokis:renovar-suscripciones')->assertSuccessful();

        $enviado = null;
        Notification::assertSentTo($dueno, AvisoDeCobro::class, function (AvisoDeCobro $correo) use (&$enviado): bool {
            $enviado = $correo;

            return $correo->claveDeCorreo() === 'plan_factura_generada';
        });

        $html = $enviado->toMail($dueno)->render()->toHtml();
        $this->assertStringContainsString('Cómo pagar:', $html);
        $this->assertStringContainsString('Cuenta monetaria 123-456789-0', $html);

        // La campana dice lo mismo de siempre: corta, sin los datos de la cuenta.
        $campana = Notificacion::query()->where('taller_id', $taller->getKey())->where('tipo', 'plan.factura_generada')->sole();
        $this->assertStringContainsString('Ya está el comprobante de cobro', $campana->titulo);
        $this->assertStringNotContainsString('Banco Industrial', $campana->titulo);
    }
}
