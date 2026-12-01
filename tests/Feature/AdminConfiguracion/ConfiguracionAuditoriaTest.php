<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Enums\TipoDeAuditoria;
use App\Livewire\Admin\Configuracion\Auditoria;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Taller;
use App\Services\Plataforma\Configuracion\ConsultaDeAuditoria;
use App\Services\Plataforma\Configuracion\ExportadorDeAuditoria;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;

class ConfiguracionAuditoriaTest extends PruebaDeConfiguracionAdmin
{
    /**
     * Anota algo en la bitácora, con fecha propia (la tabla no deja actualizar después).
     *
     * @param  array<string, mixed>  $datos
     */
    private function registro(string $evento, string $texto, ?string $detalle = null, ?string $autor = 'Julio Mendoza', ?Carbon $cuando = null, ?Taller $taller = null, array $datos = []): void
    {
        DB::table('auditoria.registros')->insert([
            'taller_id' => $taller?->getKey(),
            'actor_nombre' => $autor,
            'categoria' => 'interno',
            'evento' => $evento,
            'descripcion' => $texto,
            'detalle' => $detalle,
            'datos' => $datos === [] ? null : json_encode($datos),
            'created_at' => $cuando ?? now(),
        ]);
    }

    /** Un registro de cada clase: cinco tipos, tres «de plataforma» sin tipo y tres de los talleres. */
    private function bitacoraVariada(): void
    {
        $this->registro('taller.creado', 'Creó el taller Mono Branding');
        $this->registro('taller.suspendido', 'Suspendió el taller La Ceiba');
        $this->registro('taller.reactivado', 'Reactivó el taller La Ceiba');
        $this->registro('impersonacion.iniciada', 'Entró como Uniformes del Sur');
        $this->registro('taller.plan_cambiado', 'Cambió el plan de Bordados Xela');
        $this->registro('interno.invitado', 'Invitó a Fernanda Ríos al equipo interno');
        $this->registro('configuracion.general', 'Cambió la configuración general de la plataforma');
        $this->registro('soporte.ticket_abierto', 'Abrió el ticket #482');
        $this->registro('plan.creado', 'Creó el plan Premium');
        $this->registro('pedido.creado', 'Creó el pedido PD-1001');
        $this->registro('usuario.invitado', 'Invitó a elder@gmail.com');
        $this->registro('acceso.password_cambiada', 'Cambió su contraseña');
    }

    // --- Tipos ------------------------------------------------------------------

    public function test_cada_evento_de_la_bitacora_cae_en_un_tipo(): void
    {
        foreach ([
            'taller.creado' => TipoDeAuditoria::Taller,
            'taller.suspendido' => TipoDeAuditoria::Suspension,
            'taller.reactivado' => TipoDeAuditoria::Suspension,
            'impersonacion.iniciada' => TipoDeAuditoria::Impersonar,
            'impersonacion.terminada' => TipoDeAuditoria::Impersonar,
            'taller.plan_cambiado' => TipoDeAuditoria::Plan,
            'interno.invitado' => TipoDeAuditoria::Interno,
            'interno.rol_cambiado' => TipoDeAuditoria::Interno,
            'taller.perfil_actualizado' => TipoDeAuditoria::Otros,
            'configuracion.flag' => TipoDeAuditoria::Otros,
            'usuario.invitado' => TipoDeAuditoria::Otros,
            'pedido.creado' => TipoDeAuditoria::Otros,
        ] as $evento => $tipo) {
            $this->assertSame($tipo, TipoDeAuditoria::desde($evento), $evento);
        }
    }

    // --- La pantalla --------------------------------------------------------------

    public function test_sin_registros_muestra_el_estado_vacio(): void
    {
        $this->pantalla(Auditoria::class)
            ->assertSee('Sin registros todavía')
            ->assertSee('va a quedar anotado acá con su nombre y la fecha')
            ->assertDontSee('Exportar registro');
    }

    public function test_entra_con_la_actividad_de_plataforma_y_los_chips_cuentan_cada_clase(): void
    {
        $this->bitacoraVariada();

        $pantalla = $this->pantalla(Auditoria::class)
            ->assertSet('filtro', 'plataforma')
            ->assertSee('Creó el taller Mono Branding')
            ->assertSee('Abrió el ticket #482')
            ->assertSee('Creó el plan Premium')
            ->assertSee('Cambió la configuración general de la plataforma')
            ->assertDontSee('Creó el pedido PD-1001')
            ->assertDontSee('Invitó a elder@gmail.com')
            ->assertDontSee('Cambió su contraseña')
            ->assertSee('El registro se guarda 24 meses y no se puede editar ni borrar desde el panel.')
            ->assertSee('Exportar registro');

        $chips = collect($pantalla->viewData('chips'))->pluck('cantidad', 'id')->all();

        $this->assertSame(['plataforma' => 9, 'taller' => 1, 'suspension' => 2, 'impersonar' => 1, 'plan' => 1, 'interno' => 1, 'otros' => 6, 'todos' => 12], $chips);
    }

    public function test_los_chips_filtran_por_tipo_y_todos_muestra_todo(): void
    {
        $this->bitacoraVariada();

        $this->pantalla(Auditoria::class)
            ->call('elegir', 'suspension')
            ->assertSet('filtro', 'suspension')
            ->assertSee('Suspendió el taller La Ceiba')->assertSee('Reactivó el taller La Ceiba')->assertDontSee('Creó el taller Mono Branding')
            ->call('elegir', 'impersonar')->assertSee('Entró como Uniformes del Sur')->assertDontSee('Suspendió')
            ->call('elegir', 'plan')->assertSee('Cambió el plan de Bordados Xela')->assertDontSee('Creó el plan Premium')
            ->call('elegir', 'interno')->assertSee('Invitó a Fernanda Ríos')
            ->call('elegir', 'taller')->assertSee('Creó el taller Mono Branding')->assertDontSee('Suspendió')
            ->call('elegir', 'otros')->assertSee('Creó el pedido PD-1001')->assertSee('Creó el plan Premium')->assertDontSee('Creó el taller Mono Branding')
            ->call('elegir', 'todos')->assertSee('Creó el pedido PD-1001')->assertSee('Creó el taller Mono Branding');
    }

    public function test_un_filtro_manipulado_no_vale(): void
    {
        $this->bitacoraVariada();

        $this->pantalla(Auditoria::class)
            ->call('elegir', "x' or 1=1 --")
            ->assertSet('filtro', 'plataforma')
            ->set('filtro', 'cualquiera')
            ->assertSee('Creó el taller Mono Branding')
            ->assertDontSee('Creó el pedido PD-1001');
    }

    public function test_la_busqueda_mira_texto_detalle_y_autor_y_respeta_el_tipo(): void
    {
        $this->registro('taller.creado', 'Creó el taller Promocionales Antigua', 'Plan Gratis · admin: Rodrigo Silva', 'Julio Mendoza');
        $this->registro('taller.creado', 'Creó el taller Textiles Mixco', null, 'Ana Ruano');
        $this->registro('interno.desactivado', 'Desactivó a Diego Solís', 'Dejó el equipo', 'Julio Mendoza');

        $this->pantalla(Auditoria::class)
            ->set('busqueda', 'antigua')->assertSee('Promocionales Antigua')->assertDontSee('Textiles Mixco')
            ->set('busqueda', 'rodrigo')->assertSee('Promocionales Antigua')->assertDontSee('Textiles Mixco')
            ->set('busqueda', 'ana ruano')->assertSee('Textiles Mixco')->assertDontSee('Promocionales Antigua')
            ->set('busqueda', 'julio')->assertSee('Promocionales Antigua')->assertSee('Diego Solís')
            ->call('elegir', 'taller')->assertSee('Promocionales Antigua')->assertDontSee('Diego Solís')
            ->set('busqueda', 'zzz')->assertSee('Ningún registro coincide')
            ->set('busqueda', '50%_')->assertSee('Ningún registro coincide');
    }

    public function test_cada_fila_dice_su_tipo_autor_y_fecha(): void
    {
        Carbon::setTestNow('2026-12-02 15:30:00');

        $this->registro('taller.suspendido', 'Suspendió el taller La Ceiba', 'Motivo: 9 días sin activar la cuenta', 'Julio Mendoza', now()->subHours(2));
        $this->registro('interno.invitado', 'Invitó a Fernanda Ríos', null, 'Julio Mendoza', now()->subDay()->setTime(16, 2));
        $this->registro('taller.creado', 'Creó el taller Textiles Mixco', null, 'Ana Ruano', Carbon::parse('2026-09-03 11:05'));
        $this->registro('taller.creado', 'Creó el taller Viejo', null, 'Ana Ruano', Carbon::parse('2025-03-04 08:00'));
        $this->registro('taller.plan_cambiado', 'Cambió el plan de X', null, null, now()->subMinutes(5));

        $this->pantalla(Auditoria::class)
            ->assertSeeInOrder(['Cambió el plan de X', 'Sistema', 'Hoy, 3:25 PM'])
            ->assertSeeInOrder(['Suspensión', 'Suspendió el taller La Ceiba', 'Motivo: 9 días sin activar la cuenta', 'Julio Mendoza', 'Hoy, 1:30 PM'])
            ->assertSee('Ayer, 4:02 PM')
            ->assertSee('3 sep, 11:05 AM')
            ->assertSee('4 mar 2025, 8:00 AM');

        Carbon::setTestNow();
    }

    public function test_entro_como_taller_muestra_el_motivo_y_la_duracion(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);

        $this->registro('impersonacion.iniciada', 'Entró como Mono Branding', 'Motivo: ticket #482', datos: ['motivo' => 'ticket #482 sobre la bordadora', 'minutos' => 30], taller: $taller);
        $this->registro('impersonacion.terminada', 'Salió de Mono Branding', 'Estuvo 14 min.', datos: ['motivo' => 'ticket #482 sobre la bordadora', 'minutos' => 14], taller: $taller);

        $this->pantalla(Auditoria::class)
            ->assertSee('Motivo: ticket #482 sobre la bordadora · hasta 30 minutos de sesión')
            ->assertSee('Motivo: ticket #482 sobre la bordadora · sesión de 14 minutos');
    }

    public function test_un_registro_de_un_taller_dice_el_taller_si_el_texto_no_lo_nombra(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Serigrafía El Quetzal']);

        $this->registro('pedido.creado', 'Creó el pedido PD-1001', 'Cliente: Cervecería', taller: $taller);
        $this->registro('taller.creado', 'Creó el taller Serigrafía El Quetzal', taller: $taller);

        $pantalla = $this->pantalla(Auditoria::class)->call('elegir', 'todos');

        $pantalla->assertSee('Cliente: Cervecería · Serigrafía El Quetzal')->assertDontSee('Creó el taller Serigrafía El Quetzal · Serigrafía El Quetzal');
    }

    public function test_pagina_de_a_veinticinco_y_los_chips_cuentan_todo(): void
    {
        foreach (range(1, 30) as $n) {
            $this->registro('taller.creado', "Creó el taller {$n}", cuando: now()->subMinutes($n));
        }

        $pantalla = $this->pantalla(Auditoria::class)
            ->assertSee('Creó el taller 1')
            ->assertSee('Creó el taller 25')
            ->assertDontSee('Creó el taller 26')
            ->assertSee('Página 1')
            ->call('nextPage')
            ->assertSee('Página 2')
            ->assertSee('Creó el taller 26')
            ->assertSee('Creó el taller 30')
            ->assertDontSee('Creó el taller 25');

        $this->assertSame(30, collect($pantalla->viewData('chips'))->firstWhere('id', 'plataforma')['cantidad']);

        // Buscar vuelve a la primera página (y con pocos resultados ya no hay páginas).
        $pantalla->set('busqueda', 'taller 2')->assertSee('Creó el taller 2')->assertDontSee('Página');
    }

    public function test_la_bitacora_es_de_solo_lectura_para_el_panel(): void
    {
        $this->registro('taller.creado', 'Creó el taller A');
        $registro = RegistroAuditoria::query()->firstOrFail();

        $this->expectException(LogicException::class);

        $registro->delete();
    }

    // --- Exportar -----------------------------------------------------------------

    private function csv($pantalla): string
    {
        return (string) base64_decode($pantalla->effects['download']['content']);
    }

    public function test_exportar_baja_un_csv_utf8_con_bom_y_deja_bitacora(): void
    {
        Carbon::setTestNow('2026-12-02 15:30:00');
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $this->registro('taller.creado', 'Creó el taller Mono Branding', 'Plan Gratis · admin: Rodrigo', 'Julio Mendoza', now()->subHour(), $taller);
        $this->registro('pedido.creado', 'Creó el pedido PD-1001', null, 'Elder Ramírez', now()->subHours(2));

        $pantalla = $this->pantalla(Auditoria::class)->call('exportar')->assertFileDownloaded('auditoria-crokis-2026-12-02.csv');
        $csv = $this->csv($pantalla);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $filas = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));

        $this->assertSame(['Fecha', 'Tipo', 'Evento', 'Descripción', 'Detalle', 'Autor', 'Taller'], $filas[0]);

        // Con el filtro de entrada (plataforma) no sale el pedido; sí la propia exportación, que es de plataforma.
        $this->assertCount(3, $filas);
        $this->assertSame('configuracion.exportacion', $filas[1][2]);
        $this->assertSame(['2026-12-02 14:30:00', 'Taller creado', 'taller.creado', 'Creó el taller Mono Branding', 'Plan Gratis · admin: Rodrigo', 'Julio Mendoza', 'Mono Branding'], $filas[2]);

        $registro = $this->bitacora('configuracion.exportacion')->sole();

        $this->assertSame('Exportó el registro de auditoría', $registro->descripcion);
        $this->assertSame(1, $registro->datos['registros']);
        $this->assertSame('plataforma', $registro->datos['filtro']);

        Carbon::setTestNow();
    }

    public function test_exportar_respeta_el_filtro_y_la_busqueda_de_la_pantalla(): void
    {
        $this->bitacoraVariada();

        $csv = $this->csv($this->pantalla(Auditoria::class)->call('elegir', 'todos')->set('busqueda', 'pedido')->call('exportar'));

        $this->assertStringContainsString('Creó el pedido PD-1001', $csv);
        $this->assertStringNotContainsString('Creó el taller Mono Branding', $csv);
        $this->assertSame('todos', $this->bitacora('configuracion.exportacion')->sole()->datos['filtro']);
    }

    public function test_exportar_protege_las_celdas_que_una_hoja_de_calculo_leeria_como_formula(): void
    {
        $this->registro('taller.creado', '=HYPERLINK("http://malo.test","clic")', '+cmd|calc', '@usuario');
        $this->registro('taller.creado', "-2+3\tx", "\r=1+1", 'Normal');

        $csv = $this->csv($this->pantalla(Auditoria::class)->call('exportar'));

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+cmd|calc", $csv);
        $this->assertStringContainsString("'@usuario", $csv);
        $this->assertStringContainsString("'-2+3", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);

        $this->assertSame("'=1", ExportadorDeAuditoria::sinFormula('=1'));
        $this->assertSame('1+1', ExportadorDeAuditoria::sinFormula('1+1'));
        $this->assertSame('', ExportadorDeAuditoria::sinFormula(''));
    }

    public function test_exportar_tiene_limite_por_minuto(): void
    {
        $this->registro('taller.creado', 'Creó el taller A');
        RateLimiter::clear('exportar-auditoria:'.$this->admin->getKey());

        $pantalla = $this->pantalla(Auditoria::class);

        foreach (range(1, 3) as $n) {
            $pantalla->call('exportar')->assertSet('aviso', null)->assertFileDownloaded();
        }

        $pantalla->call('exportar')->assertSet('aviso', 'Exportaste varias veces seguidas. Esperá un minuto y volvé a intentar.')->assertSee('Exportaste varias veces seguidas.');

        // Cada exportación que salió quedó anotada; la rechazada, no.
        $this->assertCount(3, $this->bitacora('configuracion.exportacion'));
    }

    public function test_la_consulta_cuenta_lo_mismo_que_los_chips(): void
    {
        $this->bitacoraVariada();

        $consulta = app(ConsultaDeAuditoria::class);

        foreach (['todos' => 12, 'plataforma' => 9, 'otros' => 6, 'taller' => 1, 'suspension' => 2, 'impersonar' => 1, 'plan' => 1, 'interno' => 1] as $filtro => $cantidad) {
            $this->assertSame($cantidad, $consulta->consulta($filtro)->count(), $filtro);
        }

        $this->assertSame($consulta->conteos()['todos'], $consulta->consulta('todos')->count());
    }
}
