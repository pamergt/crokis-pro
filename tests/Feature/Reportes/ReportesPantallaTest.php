<?php

namespace Tests\Feature\Reportes;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Reportes;
use App\Livewire\Taller\Reportes\Contenido;
use App\Models\Seguridad\Usuario;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * La pantalla de Reportes en cada estado: cargando, con datos, vacía y sin
 * lo que habla de dinero. Reloj fijo: viernes 4 de septiembre de 2026.
 */
class ReportesPantallaTest extends PruebaDeReportes
{
    private function pagina(?Usuario $usuario = null, ?string $rango = null): Testable
    {
        $this->trabajarEn($this->taller, $usuario ?? $this->duenoDe($this->taller));

        return Livewire::withoutLazyLoading()
            ->withQueryParams($rango === null ? [] : ['rango' => $rango])
            ->test(Reportes::class);
    }

    private function contenido(?Usuario $usuario = null, string $rango = '30-dias'): Testable
    {
        $this->trabajarEn($this->taller, $usuario ?? $this->duenoDe($this->taller));

        return Livewire::withoutLazyLoading()->test(Contenido::class, ['rango' => $rango]);
    }

    private function conVentas(): void
    {
        $cliente = $this->cliente('Colegio Belén');
        $playera = $this->servicio('Playera 1 color');
        $this->entregado($cliente, '2026-09-02 10:00:00', [[$playera, 100, 10_000]]);
        $this->entregado($cliente, '2026-08-20 10:00:00', [[$playera, 50, 10_000]]);
        $this->trabajo($this->venta($cliente, '2026-09-03 10:00:00', 100_000), $this->maquina('Pulpo automático'), '2026-09-03', 12);
    }

    public function test_la_pagina_responde_con_el_selector_la_fecha_y_el_skeleton_sin_calcular_nada(): void
    {
        $this->conVentas();

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/reportes')
            ->assertOk()
            ->assertSee('Cómo va tu producción')
            ->assertSeeInOrder(['7 días', '30 días', 'Este mes', 'Trimestre'])
            ->assertSee('6 ago – 4 sep 2026')
            ->assertSee('Exportar')
            ->assertSee('Cargando tus reportes…')
            ->assertDontSee('Ventas en el tiempo');
    }

    public function test_con_datos_dibuja_las_cifras_la_grafica_y_las_cuatro_tarjetas(): void
    {
        $this->conVentas();

        $this->pagina()
            ->assertSee('Ventas')
            ->assertSee('Q 16,000')
            ->assertSee('Pedidos completados')
            ->assertSee('Ticket promedio')
            ->assertSee('Entregas a tiempo')
            ->assertSee('vs. anterior')
            ->assertSee('Ventas en el tiempo')
            ->assertSee('Facturado por día de entrega, comparado con el periodo anterior')
            ->assertSee('Mejor día')
            ->assertSee('Promedio del periodo')
            ->assertSee('Periodo anterior')
            ->assertSee('Sem 36')
            ->assertSee('<polyline', false)
            ->assertSee('Pedidos por técnica')
            ->assertSee('Serigrafía')
            ->assertSee('Uso de máquinas')
            ->assertSee('Pulpo automático')
            ->assertSee('12 de 171 h')
            ->assertSee('Top de servicios')
            ->assertSee('Playera 1 color')
            ->assertSee('De dónde viene el negocio')
            ->assertSee('Clientes nuevos')
            ->assertDontSee('Todavía no hay datos suficientes');
    }

    public function test_el_contenido_avisa_a_la_barra_superior_cuanto_se_vendio(): void
    {
        $this->conVentas();

        $this->contenido()
            ->assertDispatched('subtitulo', texto: 'Q 16,000 vendidos · 3 pedidos completados en 30 días');

        $this->contenido(rango: '7-dias')
            ->assertDispatched('subtitulo', texto: 'Q 11,000 vendidos · 2 pedidos completados en 7 días');
    }

    public function test_sin_pedidos_completados_muestra_el_estado_vacio_con_el_acceso_a_pedidos(): void
    {
        $this->contenido()
            ->assertSee('Todavía no hay datos suficientes')
            ->assertSee('Los reportes se arman con tus pedidos entregados.')
            ->assertSee('Ir a mis pedidos')
            ->assertSee('href="'.route('taller.pedidos').'"', false)
            ->assertDontSee('Ventas en el tiempo')
            ->assertDispatched('subtitulo', texto: 'Cómo va tu producción');
    }

    public function test_el_estado_vacio_no_ofrece_ir_a_pedidos_a_quien_no_puede_verlos(): void
    {
        $this->limitarRol(ClaveRol::Gerente, ['inicio.ver', 'reportes.ver']);

        $this->contenido($this->miembro(ClaveRol::Gerente))
            ->assertSee('Todavía no hay datos suficientes')
            ->assertDontSee('Ir a mis pedidos');
    }

    public function test_sin_permiso_para_ver_precios_no_aparece_ningun_monto(): void
    {
        $this->conVentas();
        $this->limitarRol(ClaveRol::Gerente, ['inicio.ver', 'reportes.ver', 'pedidos.ver']);

        $this->contenido($this->miembro(ClaveRol::Gerente))
            ->assertSee('Pedidos completados')
            ->assertSee('Entregas a tiempo')
            ->assertSee('Pedidos por técnica')
            ->assertSee('Uso de máquinas')
            ->assertSee('3 pedidos completados, repartidos por técnica')
            ->assertDontSee('Ticket promedio')
            ->assertDontSee('Ventas en el tiempo')
            ->assertDontSee('Top de servicios')
            ->assertDontSee('De dónde viene el negocio')
            ->assertDontSee('Q ')
            ->assertDispatched('subtitulo', texto: '3 pedidos completados en 30 días');
    }

    public function test_una_tecnica_sin_pedidos_dice_sin_pedidos(): void
    {
        $this->conVentas();
        $this->servicio('Taza sublimada', 'sublimacion');

        $this->contenido()->assertSee('Sublimación')->assertSee('Sin pedidos');
    }

    public function test_una_maquina_poco_usada_se_marca_como_desaprovechada(): void
    {
        $this->conVentas();
        $this->maquina('Bordadora', 40, tecnica: 'bordado');

        $this->contenido()->assertSee('0 de 171 h · máquina desaprovechada');
    }

    public function test_sin_maquinas_activas_con_horas_lo_dice(): void
    {
        $this->venta($this->cliente('Colegio Belén'), '2026-09-02 10:00:00', 1_000_000);
        $this->maquina('Pulpo en mantenimiento', 40, ['activa' => false]);

        $this->contenido()->assertSee('Todavía no tenés máquinas activas con horas por semana declaradas.');
    }

    public function test_el_origen_dice_si_el_taller_vive_de_clientes_que_vuelven_o_entra_a_clientes_nuevos(): void
    {
        $repite = $this->cliente('Colegio Belén');
        $this->venta($repite, '2026-07-01 10:00:00', 1_000_000);
        $this->venta($repite, '2026-09-02 10:00:00', 8_000_000);
        $this->venta($this->cliente('Cafetería La Ceiba'), '2026-09-02 10:00:00', 2_000_000);

        $this->contenido()
            ->assertSee('Tu taller vive de clientes que vuelven: 80% de la facturación.')
            ->assertSee('1 cliente que ya te había comprado antes')
            ->assertSee('1 cliente que te compró por primera vez')
            ->assertSee('80% del total')
            ->assertSee('20% del total');

        $this->venta($this->cliente('Hotel Antigua Real'), '2026-09-03 10:00:00', 30_000_000);

        $this->contenido()
            ->assertSee('Estás entrando bien a clientes nuevos (80% de la facturación).')
            ->assertSee('2 clientes que te compraron por primera vez');
    }

    public function test_el_rango_sale_de_la_url_y_un_valor_raro_vuelve_al_de_siempre(): void
    {
        $this->pagina()->assertSet('rango', '30-dias')->assertSee('6 ago – 4 sep 2026');
        $this->pagina(rango: '7-dias')->assertSet('rango', '7-dias')->assertSee('29 ago – 4 sep 2026');
        $this->pagina(rango: 'este-mes')->assertSee('1 – 4 sep 2026');
        $this->pagina(rango: 'trimestre')->assertSee('1 jul – 4 sep 2026');
        $this->pagina(rango: 'cualquier-cosa')->assertSet('rango', '30-dias')->assertSee('6 ago – 4 sep 2026');
    }

    public function test_elegir_un_rango_lo_cambia_y_uno_inexistente_se_ignora(): void
    {
        $this->pagina()
            ->call('elegirRango', 'trimestre')
            ->assertSet('rango', 'trimestre')
            ->assertSee('1 jul – 4 sep 2026')
            ->assertSee('rango=trimestre', false)
            ->call('elegirRango', 'ayer')
            ->assertSet('rango', 'trimestre');
    }

    public function test_el_rango_del_contenido_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->contenido()->set('rango', '7-dias');
    }

    public function test_el_enlace_de_exportar_lleva_el_rango_que_se_esta_mirando(): void
    {
        $this->pagina(rango: '7-dias')
            ->assertSee('href="'.route('taller.reportes.exportar', ['rango' => '7-dias']).'"', false);
    }
}
