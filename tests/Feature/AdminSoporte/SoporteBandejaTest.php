<?php

namespace Tests\Feature\AdminSoporte;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\OrigenDeMensaje;
use App\Enums\PrioridadDeTicket;
use App\Models\Seguridad\Usuario;
use App\Services\Soporte\BandejaDeTickets;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;

/**
 * La bandeja ya cargada: los números de arriba, los chips, los filtros, el
 * buscador y los estados vacío y sin resultados. Fechas fijas: martes
 * 1 de diciembre de 2026, 10:00.
 */
class SoporteBandejaTest extends PruebaDeSoporte
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
    }

    public function test_muestra_los_tickets_de_todos_los_talleres_con_su_numero_estado_y_asignado(): void
    {
        $mono = $this->crearTaller(['nombre' => 'Mono Branding']);
        $sur = $this->crearTaller(['nombre' => 'Uniformes del Sur']);
        $ana = Usuario::factory()->interno(ClaveRol::Soporte)->create(['nombre' => 'Ana Ruano']);

        $sinAsignar = $this->ticket($mono, null, ['asunto' => 'No me deja agregar la bordadora nueva', 'prioridad' => PrioridadDeTicket::Alta]);
        $atendido = $this->ticket($sur, null, ['asunto' => 'Cómo cobro el anticipo', 'estado' => EstadoDeTicket::EnProgreso, 'asignado_a_id' => $ana->getKey()]);

        $this->bandeja($this->crearInterno(ClaveRol::Soporte))
            ->assertSee($sinAsignar->numeroVisible())
            ->assertSee('No me deja agregar la bordadora nueva')
            ->assertSee('Mono Branding')
            ->assertSee($this->duenoDe($mono)->nombre)
            ->assertSee('Abierto')
            ->assertSee('Alta')
            ->assertSee('Sin asignar')
            ->assertSee($atendido->numeroVisible())
            ->assertSee('Uniformes del Sur')
            ->assertSee('En progreso')
            ->assertSee('Ana Ruano');
    }

    public function test_los_numeros_de_arriba_y_los_chips_cuentan_toda_la_bandeja(): void
    {
        $taller = $this->crearTaller();
        $agente = $this->crearInterno();

        $this->ticket($taller, null, ['estado' => EstadoDeTicket::Abierto]);
        $this->ticket($taller, null, ['estado' => EstadoDeTicket::Abierto, 'asignado_a_id' => $agente->getKey()]);
        $this->ticket($taller, null, ['estado' => EstadoDeTicket::EnProgreso, 'asignado_a_id' => $agente->getKey()]);
        $reciente = $this->ticket($taller, null, ['estado' => EstadoDeTicket::Resuelto, 'asignado_a_id' => $agente->getKey()]);
        $reciente->forceFill(['resuelto_at' => now()->subDays(2)])->save();
        $viejo = $this->ticket($taller, null, ['estado' => EstadoDeTicket::Resuelto, 'asignado_a_id' => $agente->getKey()]);
        $viejo->forceFill(['resuelto_at' => now()->subDays(20)])->save();

        $resumen = app(BandejaDeTickets::class)->resumen();

        $this->assertSame(5, $resumen['total']);
        $this->assertSame(2, $resumen['abiertos']);
        $this->assertSame(1, $resumen['enProgreso']);
        $this->assertSame(2, $resumen['resueltos']);
        // «Resueltos» de los KPI cuenta solo los últimos 7 días; el chip, todos.
        $this->assertSame(1, $resumen['resueltosRecientes']);
        $this->assertSame(1, $resumen['sinAsignar']);

        $this->bandeja($agente)
            ->assertSee('1 sin asignar')
            ->assertSee('De los últimos 7 días')
            ->assertSeeInOrder(['Todos', '5', 'Abierto', '2', 'En progreso', '1', 'Resuelto', '2']);
    }

    public function test_mas_de_24_horas_cuenta_los_que_no_se_resolvieron_con_un_dia_o_mas(): void
    {
        $taller = $this->crearTaller();
        $this->antiguedad($this->ticket($taller), '2026-11-29 09:00:00');
        $this->antiguedad($this->ticket($taller, null, ['estado' => EstadoDeTicket::EnProgreso]), '2026-11-30 09:00:00');
        $this->antiguedad($this->ticket($taller, null, ['estado' => EstadoDeTicket::Resuelto]), '2026-11-20 09:00:00');
        $this->antiguedad($this->ticket($taller), '2026-12-01 08:00:00');

        $this->assertSame(2, app(BandejaDeTickets::class)->resumen()['masDe24Horas']);
        $this->bandeja($this->crearInterno())->assertSee('Sin respuesta desde ayer');
    }

    public function test_sin_tickets_viejos_dice_que_todo_esta_al_dia(): void
    {
        $this->ticket($this->crearTaller());

        $this->bandeja($this->crearInterno())->assertSee('Todo al día')->assertDontSee('Sin respuesta desde ayer');
    }

    public function test_la_fecha_de_cada_fila_es_relativa(): void
    {
        $taller = $this->crearTaller();
        $this->antiguedad($this->ticket($taller, null, ['asunto' => 'De hace horas']), '2026-12-01 07:00:00');
        $this->antiguedad($this->ticket($taller, null, ['asunto' => 'De ayer']), '2026-11-30 15:00:00');
        $this->antiguedad($this->ticket($taller, null, ['asunto' => 'De hace días']), '2026-11-27 15:00:00');

        $this->bandeja($this->crearInterno())
            ->assertSee('Hace 3 horas')
            ->assertSee('Ayer')
            ->assertSee('Hace 4 días');
    }

    public function test_la_vista_previa_dice_quien_escribio_lo_ultimo(): void
    {
        $taller = $this->crearTaller();
        $yo = $this->crearInterno();
        $ana = Usuario::factory()->interno(ClaveRol::Soporte)->create(['nombre' => 'Ana Ruano']);

        $mio = $this->ticket($taller, null, ['asunto' => 'Uno']);
        $this->mensaje($mio, OrigenDeMensaje::Taller, 'Primera pregunta del taller');
        $this->mensaje($mio, OrigenDeMensaje::Crokis, 'Ya lo corregí', $yo);

        $deAna = $this->ticket($taller, null, ['asunto' => 'Dos']);
        $this->mensaje($deAna, OrigenDeMensaje::Crokis, 'Le confirmo mañana', $ana);

        $delTaller = $this->ticket($taller, null, ['asunto' => 'Tres']);
        $this->mensaje($delTaller, OrigenDeMensaje::Crokis, 'Respuesta vieja', $ana);
        $this->mensaje($delTaller, OrigenDeMensaje::Taller, 'Gracias, ¿y si abona menos?');

        $this->bandeja($yo)
            ->assertSee('Vos: Ya lo corregí')
            ->assertDontSee('Primera pregunta del taller')
            ->assertSee('Ana: Le confirmo mañana')
            ->assertSee('Gracias, ¿y si abona menos?')
            ->assertDontSee('Respuesta vieja');
    }

    public function test_filtra_por_estado(): void
    {
        $taller = $this->crearTaller();
        $this->ticket($taller, null, ['asunto' => 'Pendiente de ver']);
        $this->ticket($taller, null, ['asunto' => 'Ya en marcha', 'estado' => EstadoDeTicket::EnProgreso]);
        $this->ticket($taller, null, ['asunto' => 'Cerrado el lunes', 'estado' => EstadoDeTicket::Resuelto]);

        $bandeja = $this->bandeja($this->crearInterno())
            ->assertSee('Pendiente de ver')->assertSee('Ya en marcha')->assertSee('Cerrado el lunes');

        $bandeja->call('filtrarPorEstado', 'en_progreso')
            ->assertSee('Ya en marcha')->assertDontSee('Pendiente de ver')->assertDontSee('Cerrado el lunes');

        $bandeja->call('filtrarPorEstado', 'resuelto')
            ->assertSee('Cerrado el lunes')->assertDontSee('Ya en marcha');

        // Un estado que no existe no filtra nada ni rompe la consulta.
        $bandeja->call('filtrarPorEstado', "x' or 1=1 --")
            ->assertSee('Pendiente de ver')->assertSee('Ya en marcha')->assertSee('Cerrado el lunes');
    }

    public function test_filtra_por_asignacion_y_ofrece_a_los_demas_agentes(): void
    {
        $taller = $this->crearTaller();
        $yo = Usuario::factory()->interno()->create(['nombre' => 'Julio Mendoza']);
        $ana = Usuario::factory()->interno()->create(['nombre' => 'Ana Ruano']);
        Usuario::factory()->interno(ClaveRol::Soporte)->desactivado()->create(['nombre' => 'Diego Solís']);

        $this->ticket($taller, null, ['asunto' => 'Ticket mío', 'asignado_a_id' => $yo->getKey()]);
        $this->ticket($taller, null, ['asunto' => 'Ticket de otra persona', 'asignado_a_id' => $ana->getKey()]);
        $this->ticket($taller, null, ['asunto' => 'Ticket huérfano']);

        $bandeja = $this->bandeja($yo)
            ->assertSee('Toda la bandeja')
            ->assertSee('Míos (Julio Mendoza)')
            ->assertSee('De Ana Ruano')
            ->assertDontSee('Diego Solís');

        $bandeja->set('asignacion', 'mios')->assertSee('Ticket mío')->assertDontSee('Ticket de otra persona')->assertDontSee('Ticket huérfano');
        $bandeja->set('asignacion', 'sin')->assertSee('Ticket huérfano')->assertDontSee('Ticket de otra persona')->assertDontSee('Ticket mío');
        $bandeja->set('asignacion', $ana->uuid)->assertSee('Ticket de otra persona')->assertDontSee('Ticket huérfano')->assertDontSee('Ticket mío');

        // Lo que no es una opción de la lista vuelve a «Toda la bandeja», sin error de la base.
        $bandeja->set('asignacion', 'no-es-un-uuid')->assertSee('Ticket mío')->assertSee('Ticket de otra persona')->assertSee('Ticket huérfano');
        $bandeja->set('asignacion', '8c4b0a1e-0000-4000-8000-000000000000')->assertSee('Ticket huérfano');
    }

    public function test_el_buscador_encuentra_por_numero_asunto_taller_y_autor(): void
    {
        $mono = $this->crearTaller(['nombre' => 'Mono Branding']);
        $sur = $this->crearTaller(['nombre' => 'Uniformes del Sur']);
        $paolo = $this->duenoDe($mono);
        $paolo->forceFill(['nombre' => 'Paolo López'])->save();
        $cecilia = $this->duenoDe($sur);
        $cecilia->forceFill(['nombre' => 'Cecilia Aguilar'])->save();

        $uno = $this->ticket($mono, $paolo, ['asunto' => 'La bordadora nueva']);
        $dos = $this->ticket($sur, $cecilia, ['asunto' => 'El anticipo del cincuenta']);

        $bandeja = $this->bandeja($this->crearInterno());

        $bandeja->set('busqueda', '#'.$uno->numero)->assertSee('La bordadora nueva')->assertDontSee('El anticipo del cincuenta');
        $bandeja->set('busqueda', (string) $dos->numero)->assertSee('El anticipo del cincuenta')->assertDontSee('La bordadora nueva');
        $bandeja->set('busqueda', 'ANTICIPO')->assertSee('El anticipo del cincuenta')->assertDontSee('La bordadora nueva');
        $bandeja->set('busqueda', 'mono bran')->assertSee('La bordadora nueva')->assertDontSee('El anticipo del cincuenta');
        $bandeja->set('busqueda', 'aguilar')->assertSee('El anticipo del cincuenta')->assertDontSee('La bordadora nueva');

        // Los comodines de LIKE se buscan como texto: no devuelven todo.
        $bandeja->set('busqueda', '%')->assertSee('Ningún ticket coincide')->assertDontSee('La bordadora nueva');
        $bandeja->set('busqueda', 'zzz')->assertSee('Ningún ticket coincide')
            ->assertSee('Probá con otro estado, otra asignación o borrá la búsqueda.');

        // Buscar no cambia los números de arriba ni los chips.
        $bandeja->assertSee('Todos');
    }

    public function test_los_filtros_se_combinan(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $yo = $this->crearInterno();

        $this->ticket($taller, null, ['asunto' => 'Abierto mío', 'asignado_a_id' => $yo->getKey()]);
        $this->ticket($taller, null, ['asunto' => 'Resuelto mío', 'estado' => EstadoDeTicket::Resuelto, 'asignado_a_id' => $yo->getKey()]);
        $this->ticket($taller, null, ['asunto' => 'Abierto huérfano']);

        $this->bandeja($yo)
            ->set('asignacion', 'mios')
            ->call('filtrarPorEstado', 'abierto')
            ->set('busqueda', 'mío')
            ->assertSee('Abierto mío')
            ->assertDontSee('Resuelto mío')
            ->assertDontSee('Abierto huérfano');
    }

    public function test_ver_mas_agrega_otra_pagina_y_el_boton_desaparece_al_final(): void
    {
        $taller = $this->crearTaller();
        $yo = $this->crearInterno();

        foreach (range(1, BandejaDeTickets::POR_PAGINA + 3) as $n) {
            $this->antiguedad($this->ticket($taller, null, ['asunto' => "Consulta número {$n}"]), now()->subMinutes(100 - $n));
        }

        $bandeja = $this->bandeja($yo)->assertSee('Ver más tickets');

        // Los más nuevos primero: la última creada está y la primera todavía no.
        $asuntos = collect($bandeja->viewData('filas'))->pluck('asunto');
        $this->assertCount(BandejaDeTickets::POR_PAGINA, $asuntos);
        $this->assertContains('Consulta número '.(BandejaDeTickets::POR_PAGINA + 3), $asuntos);
        $this->assertNotContains('Consulta número 1', $asuntos);

        $bandeja->call('verMas')->assertDontSee('Ver más tickets');
        $this->assertCount(BandejaDeTickets::POR_PAGINA + 3, $bandeja->viewData('filas'));
    }

    public function test_una_busqueda_nueva_vuelve_a_la_primera_pagina(): void
    {
        $taller = $this->crearTaller();
        foreach (range(1, BandejaDeTickets::POR_PAGINA + 1) as $n) {
            $this->ticket($taller, null, ['asunto' => "Consulta {$n}"]);
        }

        $bandeja = $this->bandeja($this->crearInterno())->call('verMas');
        $this->assertSame(BandejaDeTickets::POR_PAGINA * 2, $bandeja->get('limite'));

        $bandeja->set('busqueda', 'Consulta');
        $this->assertSame(BandejaDeTickets::POR_PAGINA, $bandeja->get('limite'));
    }

    public function test_el_limite_de_la_pagina_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $this->ticket($this->crearTaller());

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->bandeja($this->crearInterno())->set('limite', 100000);
    }

    public function test_sin_tickets_muestra_la_bandeja_limpia_y_sin_filtros(): void
    {
        $this->bandeja($this->crearInterno())
            ->assertSee('Bandeja limpia')
            ->assertSee('Ningún taller tiene consultas abiertas')
            ->assertDontSee('Toda la bandeja')
            ->assertDontSee('Más de 24 h');
    }

    public function test_cargar_la_lista_no_hace_una_consulta_por_ticket(): void
    {
        $taller = $this->crearTaller();
        $agente = $this->crearInterno();

        $contar = function () use ($agente): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->bandeja($agente);
            $consultas = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $consultas;
        };

        foreach (range(1, 3) as $n) {
            $ticket = $this->ticket($taller, null, ['asignado_a_id' => $agente->getKey()]);
            $this->mensaje($ticket, OrigenDeMensaje::Crokis, 'Respuesta', $agente);
        }
        $contar(); // la primera vez llena las cachés (permisos del rol)
        $con3 = $contar();

        foreach (range(1, 12) as $n) {
            $ticket = $this->ticket($taller, null, ['asignado_a_id' => $agente->getKey()]);
            $this->mensaje($ticket, OrigenDeMensaje::Crokis, 'Respuesta', $agente);
        }

        $this->assertSame($con3, $contar());
    }
}
