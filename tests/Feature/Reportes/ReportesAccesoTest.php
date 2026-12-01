<?php

namespace Tests\Feature\Reportes;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Reportes;
use App\Livewire\Taller\Reportes\Contenido;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Quién entra a Reportes y a su exportación, qué pasa cuando el plan del
 * taller no los incluye y que cada taller ve solo lo suyo.
 */
class ReportesAccesoTest extends PruebaDeReportes
{
    /**
     * @return array<string, array{ClaveRol, bool}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno, true],
            'Gerente' => [ClaveRol::Gerente, true],
            'Ventas' => [ClaveRol::Ventas, false],
            'Operario' => [ClaveRol::Operario, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_solo_dueno_y_gerente_entran_a_reportes_y_a_su_exportacion(ClaveRol $rol, bool $entra): void
    {
        $usuario = $this->miembro($rol);

        foreach (['/reportes', '/reportes?rango=7-dias', '/reportes/exportar'] as $ruta) {
            $respuesta = $this->entrarComo($usuario, $this->taller)->get($ruta);

            $entra ? $respuesta->assertOk() : $respuesta->assertForbidden();
        }
    }

    #[DataProvider('roles')]
    public function test_los_componentes_validan_el_permiso_por_su_cuenta(ClaveRol $rol, bool $entra): void
    {
        $this->trabajarEn($this->taller, $this->miembro($rol));

        foreach ([Reportes::class => [], Contenido::class => ['rango' => '30-dias']] as $componente => $parametros) {
            $prueba = Livewire::withoutLazyLoading()->test($componente, $parametros);

            $entra ? $prueba->assertOk() : $prueba->assertForbidden();
        }
    }

    public function test_una_visita_sin_sesion_va_al_ingreso(): void
    {
        $this->get('/reportes')->assertRedirect(route('acceso.ingresar'));
        $this->get('/reportes/exportar')->assertRedirect(route('acceso.ingresar'));
    }

    public function test_el_menu_lleva_a_reportes(): void
    {
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/')
            ->assertSee('href="'.route('taller.reportes').'"', false);
    }

    public function test_con_un_plan_sin_reportes_la_pantalla_invita_a_mejorar_el_plan_a_quien_ve_la_facturacion(): void
    {
        $taller = $this->tallerConPlan(incluyeReportes: false);
        $this->venta($this->cliente('Colegio Belén', $taller), '2026-09-02 10:00:00', 1_000_000);

        $this->entrarComo($this->duenoDe($taller), $taller)
            ->get('/reportes')
            ->assertOk()
            ->assertSee('Tu plan actual no incluye reportes')
            ->assertSee('Mejorar mi plan')
            ->assertSee('href="'.route('taller.configuracion', 'plan').'"', false)
            ->assertDontSee('Exportar')
            ->assertDontSee('Cargando tus reportes');
    }

    public function test_con_un_plan_sin_reportes_quien_no_ve_la_facturacion_recibe_la_nota_sin_el_enlace(): void
    {
        $taller = $this->tallerConPlan(incluyeReportes: false);

        $this->entrarComo($this->miembro(ClaveRol::Gerente, $taller), $taller)
            ->get('/reportes')
            ->assertOk()
            ->assertSee('Tu plan actual no incluye reportes')
            ->assertSee('Pedile a quien administra el taller que mejore el plan.')
            ->assertDontSee('Mejorar mi plan')
            ->assertDontSee(route('taller.configuracion', 'plan'));
    }

    public function test_con_un_plan_sin_reportes_ni_el_reporte_ni_la_exportacion_responden(): void
    {
        $taller = $this->tallerConPlan(incluyeReportes: false);
        $dueno = $this->duenoDe($taller);
        $this->venta($this->cliente('Colegio Belén', $taller), '2026-09-02 10:00:00', 1_000_000);

        $this->entrarComo($dueno, $taller)->get('/reportes/exportar')->assertForbidden();

        $this->trabajarEn($taller, $dueno);
        Livewire::withoutLazyLoading()->test(Contenido::class, ['rango' => '30-dias'])->assertForbidden();
    }

    public function test_un_taller_sin_suscripcion_vigente_no_incluye_reportes(): void
    {
        $this->taller->suscripciones()->update(['vigente' => false]);

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/reportes')
            ->assertSee('Tu plan actual no incluye reportes');
    }

    public function test_cada_taller_ve_solo_su_reporte(): void
    {
        $otro = $this->crearTaller();
        $this->venta($this->cliente('Cliente ajeno', $otro), '2026-09-02 10:00:00', 7_700_000);
        $this->venta($this->cliente('Cliente propio'), '2026-09-02 10:00:00', 1_100_000);

        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::withoutLazyLoading()->test(Contenido::class, ['rango' => '30-dias'])
            ->assertSee('Q 11,000')
            ->assertDontSee('Q 77,000');
    }
}
