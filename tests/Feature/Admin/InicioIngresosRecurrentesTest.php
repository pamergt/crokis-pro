<?php

namespace Tests\Feature\Admin;

use App\Enums\ClaveRol;
use App\Enums\EstadoSuscripcion;
use App\Livewire\Admin\Inicio;
use App\Models\Plataforma\Plan;
use App\Services\Plataforma\Dashboard\CifrasDeSuscripciones;
use Tests\Feature\AdminPlanes\PruebaDePlanes;

/**
 * Los ingresos recurrentes mensuales (MRR) y las suscripciones por plan del
 * dashboard del panel: la cifra sale de la base y solo cuenta lo que cobra de
 * verdad (al día, de un plan de pago), a precio de lista.
 */
class InicioIngresosRecurrentesTest extends PruebaDePlanes
{
    private Plan $gratis;

    private Plan $pro;

    private Plan $multi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gratis = $this->gratis();
        $this->pro = $this->pro();
        $this->multi = $this->multi();
    }

    private function mrr(): int
    {
        return app(CifrasDeSuscripciones::class)->calcular()->ingresoRecurrenteCentavos;
    }

    public function test_suma_el_precio_mensual_equivalente_de_las_suscripciones_al_dia_de_planes_de_pago(): void
    {
        $this->tallerCon('Pro mensual', $this->pro);
        $this->tallerCon('Multitaller mensual', $this->multi);
        // El anual vale la doceava parte: 349 000 / 12 = 29 083.33 → 29 083.
        $this->tallerCon('Pro anual', $this->pro, suscripcion: ['ciclo' => 'anual', 'monto_centavos' => 349_000]);

        $this->assertSame(34_900 + 59_900 + 29_083, $this->mrr());
    }

    public function test_el_anual_se_divide_en_doce_y_se_redondea(): void
    {
        // 100 / 12 = 8.33 → 8; 107 / 12 = 8.92 → 9.
        $this->tallerCon('Anual A', $this->pro, suscripcion: ['ciclo' => 'anual', 'monto_centavos' => 100]);
        $this->tallerCon('Anual B', $this->pro, suscripcion: ['ciclo' => 'anual', 'monto_centavos' => 107]);

        $this->assertSame(17, $this->mrr());
    }

    public function test_usa_el_precio_de_lista_de_la_suscripcion_y_no_el_actual_del_plan_ni_descuentos(): void
    {
        $this->tallerCon('Precio viejo', $this->pro, suscripcion: ['monto_centavos' => 30_000]);
        $this->pro->forceFill(['precio_mensual_centavos' => 40_000])->save();

        $this->assertSame(30_000, $this->mrr());
    }

    public function test_no_cuentan_pruebas_cortesias_pendientes_canceladas_ni_el_plan_gratis(): void
    {
        $this->tallerCon('Cuenta', $this->pro);
        $this->tallerCon('En prueba', $this->pro, EstadoSuscripcion::Prueba, ['ciclo' => 'prueba', 'monto_centavos' => 34_900]);
        $this->tallerCon('Cortesía', $this->pro, suscripcion: ['ciclo' => 'sin_cobro', 'monto_centavos' => 0]);
        $this->tallerCon('Pago pendiente', $this->pro, EstadoSuscripcion::Pendiente);
        $this->tallerCon('Cancelada', $this->pro, EstadoSuscripcion::Cancelada, ['cancelada_at' => now()]);
        $this->tallerCon('Gratis', $this->gratis);
        $historial = $this->tallerCon('Con historial', $this->pro, suscripcion: ['vigente' => false]);
        $this->tallerCon('Eliminado', $this->pro)->delete();

        $this->assertSame(34_900, $this->mrr());
        $this->assertNotNull($historial);
    }

    public function test_las_suscripciones_por_plan_cuentan_las_vigentes_no_canceladas_en_el_orden_de_los_planes(): void
    {
        $this->tallerCon('Gratis 1', $this->gratis);
        $this->tallerCon('Gratis 2', $this->gratis);
        $this->tallerCon('Pro 1', $this->pro);
        $this->tallerCon('Pro en prueba', $this->pro, EstadoSuscripcion::Prueba, ['ciclo' => 'prueba']);
        $this->tallerCon('Pro pendiente', $this->pro, EstadoSuscripcion::Pendiente);
        $this->tallerCon('Pro cancelada', $this->pro, EstadoSuscripcion::Cancelada, ['cancelada_at' => now()]);
        $this->tallerCon('Pro eliminado', $this->pro)->delete();

        $porPlan = collect(app(CifrasDeSuscripciones::class)->calcular()->porPlan)->mapWithKeys(fn ($plan): array => [$plan->plan => $plan->cantidad])->all();

        $this->assertSame(['Gratis' => 2, 'Crokis Pro · Taller' => 3], $porPlan);
        $this->assertSame(['Gratis', 'Crokis Pro · Taller'], array_keys($porPlan));
    }

    public function test_sin_suscripciones_el_ingreso_es_cero(): void
    {
        $this->assertSame(0, $this->mrr());
        $this->assertSame([], app(CifrasDeSuscripciones::class)->calcular()->porPlan);
    }

    // --- La pantalla -------------------------------------------------------------------

    public function test_el_dashboard_muestra_los_ingresos_recurrentes_junto_al_resumen_y_las_suscripciones_por_plan(): void
    {
        $this->tallerCon('Pro mensual', $this->pro);
        $this->tallerCon('Pro anual', $this->pro, suscripcion: ['ciclo' => 'anual', 'monto_centavos' => 349_000]);
        $this->tallerCon('Multitaller', $this->multi);
        $this->tallerCon('Gratis', $this->gratis);

        $this->pantalla(Inicio::class, $this->crearInterno())
            ->assertSee('4 talleres')
            ->assertSee('Q 1,238.83 de ingresos recurrentes al mes')
            ->assertSee('Suscripciones por plan')
            ->assertSeeInOrder(['Gratis', '1 taller', 'Crokis Pro · Taller', '2 talleres', 'Crokis Pro · Multitaller', '1 taller']);
    }

    public function test_el_equipo_de_soporte_tambien_lo_ve_porque_es_parte_del_dashboard(): void
    {
        $this->tallerCon('Pro mensual', $this->pro);

        $this->pantalla(Inicio::class, $this->crearInterno(ClaveRol::Soporte))
            ->assertSee('Q 349 de ingresos recurrentes al mes');
    }

    public function test_sin_talleres_no_hay_resumen_de_ingresos(): void
    {
        $this->pantalla(Inicio::class, $this->crearInterno())
            ->assertSee('Sin talleres registrados todavía')
            ->assertDontSee('ingresos recurrentes')
            ->assertDontSee('Suscripciones por plan');
    }

    public function test_con_talleres_pero_sin_cobros_dice_cero_y_no_muestra_planes_vacios(): void
    {
        $this->tallerCon('Pro en prueba', $this->pro, EstadoSuscripcion::Prueba, ['ciclo' => 'prueba']);

        $this->pantalla(Inicio::class, $this->crearInterno())
            ->assertSee('Q 0 de ingresos recurrentes al mes')
            ->assertSee('Crokis Pro · Taller')
            ->assertSee('1 taller');
    }
}
