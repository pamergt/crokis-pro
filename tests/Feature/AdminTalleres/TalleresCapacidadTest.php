<?php

namespace Tests\Feature\AdminTalleres;

use App\Enums\ClaveRol;
use App\Enums\EstadoTaller;
use App\Services\Plataforma\Talleres\PanoramaDeCapacidad;
use App\Services\Plataforma\Talleres\SemaforoDeCapacidad;
use App\Services\Plataforma\Talleres\TarjetaDeCapacidad;
use Livewire\Features\SupportTesting\Testable;

/**
 * Capacidad y carga de la semana: horas de las máquinas activas contra las
 * horas programadas de lunes a domingo (del 7 al 13 de septiembre de 2026).
 */
class TalleresCapacidadTest extends PruebaDeTalleres
{
    public function test_calcula_porcentaje_horas_libres_y_pedidos_que_caben(): void
    {
        $taller = $this->tallerDe('Serigrafía El Quetzal');
        $this->horas($taller, $this->maquina($taller, 'serigrafia', 104), '2026-09-08', 61);

        $tarjeta = $this->tarjetas($this->capacidad())['Serigrafía El Quetzal'];

        $this->assertSame(104, $tarjeta->horasDeCapacidad);
        $this->assertSame(61, $tarjeta->horasUsadas);
        $this->assertSame(59, $tarjeta->porcentaje);
        $this->assertSame(43, $tarjeta->horasLibres());
        $this->assertSame(6, $tarjeta->pedidosCaben, 'floor(43 ÷ 7)');
        $this->assertSame(SemaforoDeCapacidad::ConMargen, $tarjeta->semaforo);

        $this->capacidad()
            ->assertSee('59%')
            ->assertSee('61 de 104 h por semana')
            ->assertSee('Tiene 43 h libres: le caben unos 6 pedidos más esta semana.')
            ->assertSee('Con margen');
    }

    public function test_un_taller_con_89_por_ciento_esta_ajustado_y_dice_cuantos_pedidos_mas_aguanta(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $this->horas($taller, $this->maquina($taller, 'serigrafia', 70), '2026-09-07', 68);
        $this->horas($taller, $this->maquina($taller, 'bordado', 68), '2026-09-08', 62);
        $this->horas($taller, $this->maquina($taller, 'dtf', 70), '2026-09-13', 56);

        $tarjeta = $this->tarjetas($this->capacidad())['Mono Branding'];

        $this->assertSame(208, $tarjeta->horasDeCapacidad);
        $this->assertSame(186, $tarjeta->horasUsadas);
        $this->assertSame(89, $tarjeta->porcentaje);
        $this->assertSame(SemaforoDeCapacidad::Ajustado, $tarjeta->semaforo);
        $this->assertSame(3, $tarjeta->pedidosCaben);
        $this->assertSame('Le queda poco margen (22 h). Aguanta 3 pedidos más sin apretarse.', $tarjeta->lectura());
    }

    public function test_un_taller_al_tope_dice_que_si_le_entra_mas_se_atrasa(): void
    {
        $taller = $this->tallerDe('Uniformes del Sur');
        $this->horas($taller, $this->maquina($taller, 'serigrafia', 152), '2026-09-08', 141);

        $this->capacidad()
            ->assertSee('93%')
            ->assertSee('Saturado')
            ->assertSee('Está al tope: solo le quedan 11 h libres. Si le entra más trabajo, se atrasa.');
    }

    public function test_el_semaforo_cambia_en_75_y_en_90_por_ciento(): void
    {
        $this->assertSame(SemaforoDeCapacidad::ConMargen, SemaforoDeCapacidad::paraPorcentaje(74));
        $this->assertSame(SemaforoDeCapacidad::Ajustado, SemaforoDeCapacidad::paraPorcentaje(75));
        $this->assertSame(SemaforoDeCapacidad::Ajustado, SemaforoDeCapacidad::paraPorcentaje(89));
        $this->assertSame(SemaforoDeCapacidad::Saturado, SemaforoDeCapacidad::paraPorcentaje(90));
        $this->assertSame(SemaforoDeCapacidad::Saturado, SemaforoDeCapacidad::paraPorcentaje(130));
    }

    public function test_las_tecnicas_van_de_mayor_a_menor_capacidad_con_sus_horas_usadas(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $this->horas($taller, $this->maquina($taller, 'bordado', 68), '2026-09-08', 62);
        $this->horas($taller, $this->maquina($taller, 'serigrafia', 70), '2026-09-08', 68);
        $this->horas($taller, $this->maquina($taller, 'vinil', 16), '2026-09-08', 6);
        $this->maquina($taller, 'dtf', 24);

        $tecnicas = $this->tarjetas($this->capacidad())['Mono Branding']->tecnicas;

        $this->assertSame(
            [['Serigrafía', 70, 68, 97], ['Bordado', 68, 62, 91], ['Transfer DTF', 24, 0, 0], ['Vinil textil', 16, 6, 38]],
            array_map(static fn ($uso): array => [$uso->nombre, $uso->horasDeCapacidad, $uso->horasUsadas, $uso->porcentaje()], $tecnicas),
        );

        $this->capacidad()->assertSee('68/70 h · 97%')->assertSee('6/16 h · 38%');
    }

    public function test_los_totales_cuentan_solo_los_talleres_activos_con_capacidad(): void
    {
        $this->horas($uno = $this->tallerDe('Uno'), $this->maquina($uno, 'serigrafia', 100), '2026-09-08', 95);
        $this->horas($dos = $this->tallerDe('Dos'), $this->maquina($dos, 'serigrafia', 100), '2026-09-08', 80);
        $this->horas($tres = $this->tallerDe('Tres'), $this->maquina($tres, 'serigrafia', 100), '2026-09-08', 20);
        $this->tallerDe('Cuatro');
        // Un taller suspendido no suma, aunque tenga máquinas y trabajo.
        $suspendido = $this->tallerDe('Cinco', ['estado' => EstadoTaller::Suspendido]);
        $this->horas($suspendido, $this->maquina($suspendido, 'serigrafia', 168), '2026-09-08', 150);

        $panorama = $this->capacidad()->viewData('panorama');

        $this->assertSame(300, $panorama->horasInstaladas);
        $this->assertSame(195, $panorama->horasUsadas);
        $this->assertSame(65, $panorama->usoPromedio());
        $this->assertSame(['saturado' => 1, 'ajustado' => 1, 'margen' => 1], $panorama->conteo);

        $this->capacidad()
            ->assertSee('Capacidad instalada')
            ->assertSee('300 h')
            ->assertSee('Suma de los talleres activos, por semana')
            ->assertSee('Uso promedio')
            ->assertSee('65%')
            ->assertSee('195 h programadas de 300 h')
            ->assertSee('Entre 75% y 90% de su capacidad')
            ->assertSee('Arriba del 90%: no meterles más')
            ->assertSee('1 taller está saturado y 1 tienen margen. Por ahora esto se lee a mano');
    }

    public function test_sin_talleres_saturados_la_nota_lo_dice(): void
    {
        $taller = $this->tallerDe('Uno');
        $this->horas($taller, $this->maquina($taller, 'serigrafia', 100), '2026-09-08', 10);

        $this->capacidad()->assertSee('Ningún taller está saturado esta semana. Más adelante Crokis va a calcular esta carga sola');
    }

    public function test_un_taller_sin_maquinas_pendiente_o_suspendido_explica_por_que_no_hay_datos(): void
    {
        $this->tallerDe('Sin máquinas');
        $this->tallerPendiente('Textiles Mixco');
        $this->tallerDe('Serigrafía La Ceiba', ['estado' => EstadoTaller::Suspendido]);

        $tarjetas = $this->tarjetas($this->capacidad());

        $this->assertFalse($tarjetas['Sin máquinas']->conDatos());
        $this->assertSame('Sin capacidad declarada todavía.', $tarjetas['Sin máquinas']->nota);
        $this->assertSame('Todavía no activa su cuenta, así que no hay datos de producción.', $tarjetas['Textiles Mixco']->nota);
        $this->assertSame('Taller suspendido: no hay producción que medir.', $tarjetas['Serigrafía La Ceiba']->nota);
    }

    public function test_no_cuenta_maquinas_paradas_ni_eliminadas_ni_horas_de_otras_semanas_ni_de_otros_talleres(): void
    {
        $taller = $this->tallerDe('Uno');
        $otro = $this->tallerDe('Otro');
        $activa = $this->maquina($taller, 'serigrafia', 40);
        $this->maquina($taller, 'bordado', 30, ['activa' => false]);
        $this->maquina($taller, 'dtf', 20)->delete();
        $this->maquina($taller, 'vinil', 10, ['cantidad' => 2]);

        $this->horas($taller, $activa, '2026-09-07', 10);
        $this->horas($taller, $activa, '2026-09-13', 5);
        // Fuera de la semana: el domingo anterior y el lunes siguiente.
        $this->horas($taller, $activa, '2026-09-06', 12);
        $this->horas($taller, $activa, '2026-09-14', 12);
        // De otro taller.
        $this->horas($otro, $this->maquina($otro, 'serigrafia', 168), '2026-09-08', 20);

        $tarjeta = $this->tarjetas($this->capacidad())['Uno'];

        $this->assertSame(60, $tarjeta->horasDeCapacidad, '40 h de la máquina activa + 10 h × 2 unidades.');
        $this->assertSame(15, $tarjeta->horasUsadas);
    }

    public function test_cuenta_los_pedidos_del_mes_y_las_entregas_tarde_del_ultimo_mes(): void
    {
        $taller = $this->tallerDe('Uno');
        $this->maquina($taller, 'serigrafia', 100);

        // Diez pedidos que vencieron en el último mes: uno llegó tarde, otro sigue sin entregarse y ocho llegaron a tiempo.
        $this->pedido($taller, ['entregado_at' => '2026-09-05 12:00:00'], 'entregado_en_taller')->forceFill(['fecha_entrega' => '2026-09-03'])->save();
        $this->pedido($taller, ['fecha_entrega' => '2026-09-01'], 'en_produccion');
        foreach (range(1, 8) as $n) {
            $this->pedido($taller, ['fecha_entrega' => '2026-08-2'.($n % 5), 'entregado_at' => '2026-08-2'.($n % 5).' 10:00:00'], 'entregado_en_taller');
        }
        // Fuera de la cuenta: venció hace más de un mes, vence a futuro, rechazado.
        $this->pedido($taller, ['fecha_entrega' => '2026-07-01'], 'en_produccion');
        $this->pedido($taller, ['fecha_entrega' => '2026-09-20'], 'en_produccion');
        $this->pedido($taller, ['fecha_entrega' => '2026-09-01'], 'rechazado');

        $tarjeta = $this->tarjetas($this->capacidad())['Uno'];

        $this->assertSame(20, $tarjeta->entregasTarde);
        $this->assertSame(12, $tarjeta->pedidosDelMes, 'Todos los creados en septiembre menos el rechazado.');

        $this->capacidad()->assertSee('Pedidos este mes')->assertSee('Entregas tarde')->assertSee('20%');
    }

    public function test_un_pedido_entregado_el_dia_de_la_fecha_no_es_tarde(): void
    {
        $taller = $this->tallerDe('Uno');
        $this->maquina($taller, 'serigrafia', 100);
        $this->pedido($taller, ['fecha_entrega' => '2026-09-05', 'entregado_at' => '2026-09-05 23:30:00'], 'entregado_en_taller');

        $this->assertSame(0, $this->tarjetas($this->capacidad())['Uno']->entregasTarde);
    }

    public function test_la_busqueda_filtra_las_tarjetas_pero_no_los_totales(): void
    {
        $this->horas($uno = $this->tallerDe('Mono Branding'), $this->maquina($uno, 'serigrafia', 100), '2026-09-08', 50);
        $this->horas($dos = $this->tallerDe('Bordados Xela'), $this->maquina($dos, 'bordado', 100), '2026-09-08', 20);

        $capacidad = $this->capacidad()->set('busqueda', 'xela');

        $this->assertSame(['Bordados Xela'], array_keys($this->tarjetas($capacidad)));
        $this->assertSame(200, $capacidad->viewData('panorama')->horasInstaladas);

        $capacidad->set('busqueda', 'nadie')->assertSee('Ningún taller coincide');
    }

    public function test_muestra_una_pagina_de_tarjetas_y_ver_mas_trae_otra(): void
    {
        foreach (range(1, 30) as $n) {
            $this->tallerDe(sprintf('Taller %02d', $n), ['created_at' => now()->subDays(40 - $n)]);
        }

        $capacidad = $this->capacidad();

        $this->assertCount(24, $capacidad->viewData('panorama')->tarjetas);
        $capacidad->assertSee('Ver más talleres');

        $capacidad->call('verMas');

        $this->assertCount(30, $capacidad->viewData('panorama')->tarjetas);
        $this->assertFalse($capacidad->viewData('panorama')->hayMas);
    }

    public function test_soporte_ve_la_capacidad(): void
    {
        $taller = $this->tallerDe('Uno');
        $this->maquina($taller, 'serigrafia', 100);

        $this->lista($this->crearInterno(ClaveRol::Soporte), 'capacidad')->assertSee('Capacidad instalada')->assertDontSee('Crear taller');
    }

    private function capacidad(): Testable
    {
        return $this->lista($this->crearInterno(), 'capacidad');
    }

    /**
     * @return array<string, TarjetaDeCapacidad> Tarjetas por nombre de taller.
     */
    private function tarjetas(Testable $capacidad): array
    {
        /** @var PanoramaDeCapacidad $panorama */
        $panorama = $capacidad->viewData('panorama');

        return collect($panorama->tarjetas)->keyBy('nombre')->all();
    }
}
