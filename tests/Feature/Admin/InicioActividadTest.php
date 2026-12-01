<?php

namespace Tests\Feature\Admin;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoTaller;
use App\Enums\TipoDeNovedad;
use App\Enums\TonoDelPanel;
use App\Livewire\Admin\InicioBuscador;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\Ticket;
use App\Services\Plataforma\Dashboard\ActividadReciente;
use App\Services\Plataforma\Dashboard\FormatoDelPanel;
use App\Services\Plataforma\Dashboard\NovedadDelPanel;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * «Actividad reciente» sale de las tablas de talleres, cuentas y tickets (no de
 * la bitácora), y el buscador de la barra superior encuentra talleres por
 * nombre, NIT o correo.
 */
class InicioActividadTest extends PruebaDeInicio
{
    // --- Actividad reciente ----------------------------------------------------------

    public function test_la_actividad_junta_talleres_cuentas_y_tickets_de_todos_los_talleres(): void
    {
        $julio = Usuario::factory()->interno()->create(['nombre' => 'Julio Mendoza']);

        $nuevo = $this->pendiente('Promocionales Antigua', ['created_at' => '-40 minutes', 'creado_por_id' => $julio->getKey()]);
        $this->duenoPendiente($nuevo);

        $xela = $this->taller('Bordados Xela', ['created_at' => '-12 days', 'onboarding_completado_at' => CarbonImmutable::parse('-2 hours')]);
        $this->crearMiembro($xela, ClaveRol::Dueno, principal: true, usuario: Usuario::factory()->create(['nombre' => 'Elena Cocón'])->refresh());

        $sur = $this->taller('Uniformes del Sur', ['created_at' => '-90 days', 'onboarding_completado_at' => CarbonImmutable::parse('-80 days'), 'ultima_actividad_at' => '-1 day']);
        foreach (['2026-09-08 16:20', '2026-09-08 11:00'] as $aceptada) {
            $this->crearMiembro($sur, ClaveRol::Ventas)->membresias()->update(['aceptada_at' => CarbonImmutable::parse($aceptada)]);
        }

        $mono = $this->taller('Mono Branding', ['created_at' => '-200 days', 'ultima_actividad_at' => '-1 day']);
        $this->ticket($mono, EstadoDeTicket::Abierto, '-3 hours', ['asunto' => 'No me deja agregar máquina bordadora']);
        $this->ticket($mono, EstadoDeTicket::EnProgreso, '-2 days', ['asunto' => 'Consulta sobre capacidad']);
        $this->ticket($mono, EstadoDeTicket::Resuelto, '-3 days', ['asunto' => 'Error al guardar escalas', 'resuelto_at' => '2026-09-08 09:30']);

        $this->taller('Rotulación Pérez', ['created_at' => '-300 days', 'ultima_actividad_at' => '-21 days']);
        // Dejó de entrar hace tanto que ya se da por perdido: no es una novedad.
        $this->taller('Perdido', ['created_at' => '-400 days', 'ultima_actividad_at' => '-100 days']);

        $actividad = app(ActividadReciente::class)->consultar($this->ahora());

        // Las más nuevas primero (la de riesgo se fecha el día en que cruzó los 14 días sin entrar).
        $this->assertSame([
            'Se creó el taller Promocionales Antigua',
            'Bordados Xela activó su cuenta y completó el onboarding',
            'Ticket #'.$this->numeroDe('No me deja agregar máquina bordadora').': "No me deja agregar máquina bordadora"',
            'Uniformes del Sur agregó 2 usuarios a su taller',
            'Ticket #'.$this->numeroDe('Error al guardar escalas').' cerrado: Error al guardar escalas',
            'Ticket #'.$this->numeroDe('Consulta sobre capacidad').': "Consulta sobre capacidad"',
            'Rotulación Pérez no entra desde hace 21 días',
            'Se creó el taller Bordados Xela',
        ], array_map(fn (NovedadDelPanel $novedad) => $novedad->texto, $actividad->todo));

        $porTexto = collect($actividad->todo)->keyBy('texto');

        $creado = $porTexto['Se creó el taller Promocionales Antigua'];
        $this->assertSame(TipoDeNovedad::Taller, $creado->tipo);
        $this->assertSame('Hace 40 minutos · por Julio Mendoza', $creado->detalle);
        $this->assertSame('Invitado', $creado->chip);
        $this->assertSame(TonoDelPanel::Ambar, $creado->tonoDelChip);

        $activado = $porTexto['Bordados Xela activó su cuenta y completó el onboarding'];
        $this->assertSame(TipoDeNovedad::Cuenta, $activado->tipo);
        $this->assertSame('Hace 2 horas · dueño: Elena Cocón', $activado->detalle);
        $this->assertNull($activado->chip);

        $agregados = $porTexto['Uniformes del Sur agregó 2 usuarios a su taller'];
        $this->assertSame('Ayer, 4:20 PM', $agregados->detalle);

        $riesgo = $porTexto['Rotulación Pérez no entra desde hace 21 días'];
        $this->assertSame('Último ingreso: 19 ago', $riesgo->detalle);
        $this->assertSame('En riesgo', $riesgo->chip);
        $this->assertSame(TonoDelPanel::Coral, $riesgo->tonoDelChip);
        $this->assertArrayNotHasKey('Perdido no entra desde hace 100 días', $porTexto->all());

        $abierto = $porTexto->first(fn (NovedadDelPanel $novedad) => str_contains($novedad->texto, 'No me deja agregar'));
        $this->assertSame('Abierto', $abierto->chip);
        $this->assertSame('Hace 3 horas · Mono Branding', $abierto->detalle);

        $enProceso = $porTexto->first(fn (NovedadDelPanel $novedad) => str_contains($novedad->texto, 'Consulta sobre capacidad'));
        $this->assertSame('En proceso', $enProceso->chip);

        $cerrado = $porTexto->first(fn (NovedadDelPanel $novedad) => str_contains($novedad->texto, 'cerrado: Error al guardar escalas'));
        $this->assertSame('Cerrado', $cerrado->chip);
        $this->assertSame('Ayer, 9:30 AM · Mono Branding', $cerrado->detalle);
        $this->assertSame(TonoDelPanel::Exito, $cerrado->tonoDelChip);

        // Cada filtro trae solo lo suyo.
        $filtros = $actividad->filtros();
        $tipos = fn (string $filtro): array => collect($filtros[$filtro]['novedades'])->map(fn (NovedadDelPanel $novedad) => $novedad->tipo->value)->unique()->sort()->values()->all();

        $this->assertSame(['todo', 'taller', 'cuenta', 'ticket'], array_keys($filtros));
        $this->assertSame(['Todo', 'Talleres', 'Cuentas', 'Tickets'], array_column($filtros, 'etiqueta'));
        $this->assertSame(['cuenta', 'taller', 'ticket'], $tipos('todo'));
        $this->assertSame(['taller'], $tipos('taller'));
        $this->assertSame(['cuenta'], $tipos('cuenta'));
        $this->assertSame(['ticket'], $tipos('ticket'));
        $this->assertCount(3, $filtros['ticket']['novedades']);

        $this->pantalla($this->crearInterno(ClaveRol::Soporte))
            ->assertSee('Se creó el taller Promocionales Antigua')
            ->assertSee('Rotulación Pérez no entra desde hace 21 días')
            ->assertSee('Cerrado');
    }

    public function test_lo_que_pasó_hace_mas_de_treinta_dias_no_es_una_novedad(): void
    {
        $viejo = $this->taller('Taller viejo', ['created_at' => '-31 days', 'onboarding_completado_at' => CarbonImmutable::parse('-31 days'), 'ultima_actividad_at' => '-1 day']);
        $this->ticket($viejo, EstadoDeTicket::Abierto, '-31 days');
        $this->ticket($viejo, EstadoDeTicket::Resuelto, '-40 days', ['resuelto_at' => '-31 days']);

        $actividad = app(ActividadReciente::class)->consultar($this->ahora());

        $this->assertSame([], $actividad->todo);

        $this->pantalla($this->crearInterno())->assertSee('Nada de este tipo en los últimos días.');
    }

    public function test_cada_lista_muestra_como_mucho_ocho_y_el_asunto_se_recorta(): void
    {
        $taller = $this->taller('Mono Branding', ['created_at' => '-100 days', 'onboarding_completado_at' => CarbonImmutable::parse('-100 days')]);

        foreach (range(1, 10) as $minutos) {
            $this->ticket($taller, EstadoDeTicket::Abierto, "-{$minutos} minutes", ['asunto' => str_repeat('a', 150)]);
        }

        $filtros = app(ActividadReciente::class)->consultar($this->ahora())->filtros();

        $this->assertCount(8, $filtros['todo']['novedades']);
        $this->assertCount(8, $filtros['ticket']['novedades']);
        $this->assertSame([], $filtros['taller']['novedades']);
        // Los más nuevos primero.
        $this->assertSame('Hace 1 minuto · Mono Branding', $filtros['ticket']['novedades'][0]->detalle);
        $this->assertLessThanOrEqual(120, mb_strlen($filtros['ticket']['novedades'][0]->texto));
        $this->assertStringEndsWith('..."', $filtros['ticket']['novedades'][0]->texto);
    }

    public function test_el_asunto_de_un_ticket_se_escapa_en_pantalla(): void
    {
        $this->ticket($this->taller('Mono Branding'), atributos: ['asunto' => '<script>alert(1)</script>']);

        $this->pantalla($this->crearInterno())
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    // --- Cómo se escriben los momentos ---------------------------------------------------

    public function test_los_momentos_se_escriben_como_en_el_diseno(): void
    {
        $ahora = $this->ahora();

        foreach ([
            ['2026-09-09 14:59:40', 'Ahora mismo'],
            ['2026-09-09 14:59:00', 'Hace 1 minuto'],
            ['2026-09-09 14:20:00', 'Hace 40 minutos'],
            ['2026-09-09 13:00:00', 'Hace 2 horas'],
            ['2026-09-09 00:10:00', 'Hace 14 horas'],
            ['2026-09-08 16:20:00', 'Ayer, 4:20 PM'],
            ['2026-09-08 00:05:00', 'Ayer, 12:05 AM'],
            ['2026-09-07 09:00:00', 'Lunes, 9:00 AM'],
            ['2026-09-03 08:00:00', 'Jueves, 8:00 AM'],
            ['2026-09-02 15:00:00', '2 sep, 3:00 PM'],
            ['2026-06-18 10:14:00', '18 jun, 10:14 AM'],
        ] as [$momento, $esperado]) {
            $this->assertSame($esperado, FormatoDelPanel::momento(CarbonImmutable::parse($momento), $ahora), $momento);
        }

        // Un momento que llega con otra zona horaria se lee en la de la aplicación.
        $this->assertSame('Ayer, 4:20 PM', FormatoDelPanel::momento(FormatoDelPanel::instante('2026-09-08 22:20:00+00'), $ahora));
    }

    public function test_las_duraciones_y_los_dias_se_abrevian(): void
    {
        $this->assertSame(['1 min', '35 min', '1 h', '4 h', '2 d'], array_map(FormatoDelPanel::duracion(...), [0, 35, 60, 240, 2 * 24 * 60]));
        $this->assertSame(['hoy', 'hace 1 día', 'hace 9 días'], array_map(FormatoDelPanel::haceDias(...), [0, 1, 9]));
    }

    // --- Buscador de la barra superior --------------------------------------------------

    public function test_el_buscador_encuentra_por_nombre_nit_y_correo_del_taller_o_del_dueno(): void
    {
        $mono = $this->taller('Mono Branding', ['nit' => '2841902-6', 'correo' => 'hola@monobranding.gt', 'municipio_zona' => 'Zona 9', 'ultima_actividad_at' => '-1 day']);
        $this->crearMiembro($mono, ClaveRol::Dueno, principal: true, usuario: Usuario::factory()->create(['correo' => 'paolo@propietario.gt'])->refresh());
        $this->crearMiembro($mono, ClaveRol::Ventas);
        $this->crearMiembro($mono, ClaveRol::Operario);
        $this->taller('Bordados Xela');

        $buscar = fn (string $texto) => $this->buscador($texto);

        foreach (['mono bran', 'MONO', '2841902', 'monobranding.gt', 'propietario.gt'] as $texto) {
            $buscar($texto)->assertSee('Mono Branding')->assertDontSee('Bordados Xela');
        }

        $buscar('Mono')
            ->assertSee('MB')
            ->assertSee('Guatemala · Zona 9 · 3 usuarios')
            ->assertSee('Activo')
            ->assertSee('href="'.route('admin.talleres.detalle', $mono->uuid).'"', false);

    }

    public function test_el_buscador_pide_dos_letras_y_dice_cuando_nada_coincide(): void
    {
        $this->taller('Mono Branding');

        $this->buscador('m')->assertDontSee('Mono Branding')->assertDontSee('Ningún taller coincide');
        $this->buscador('   ')->assertDontSee('Ningún taller coincide');
        $this->buscador('zzz')->assertSee('Ningún taller coincide con "zzz".', false);
    }

    public function test_el_buscador_trata_los_comodines_como_texto(): void
    {
        $this->taller('Mono Branding');
        $this->taller('Descuento 100% Gt');

        $this->buscador('%%')->assertDontSee('Mono Branding')->assertSee('Ningún taller coincide');
        $this->buscador('_o')->assertDontSee('Mono Branding');
        $this->buscador('100%')->assertSee('Descuento 100% Gt')->assertDontSee('Mono Branding');
    }

    public function test_el_buscador_muestra_el_estado_de_cada_taller_y_no_lista_los_eliminados(): void
    {
        $this->taller('Taller con uso', ['ultima_actividad_at' => '-3 days']);
        $this->taller('Taller sin uso', ['ultima_actividad_at' => '-20 days']);
        $this->pendiente('Taller pendiente', ['municipio_zona' => 'Mixco']);
        $this->taller('Taller suspendido', ['estado' => EstadoTaller::Suspendido]);
        $this->taller('Taller eliminado')->delete();

        $html = $this->buscador('Taller')->html();

        $this->assertStringContainsString('Taller con uso', $html);
        $this->assertStringNotContainsString('Taller eliminado', $html);
        foreach (['Activo', 'Sin uso', 'Pendiente', 'Suspendido'] as $estado) {
            $this->assertStringContainsString(">{$estado}</span>", $html);
        }
        $this->assertStringContainsString('Guatemala · Mixco · invitación enviada', $html);
        $this->assertStringContainsString('Guatemala · Zona', $html);
        $this->assertStringContainsString('0 usuarios', $html);
    }

    public function test_el_buscador_trae_seis_talleres_por_orden_alfabetico(): void
    {
        foreach (range(1, 8) as $numero) {
            $this->taller("Taller {$numero}");
        }

        $html = $this->buscador('Taller')->html();

        $this->assertSame(6, preg_match_all('/>Taller \d</', $html));
        $this->assertStringContainsString('Taller 1', $html);
        $this->assertStringNotContainsString('Taller 7', $html);
    }

    public function test_el_buscador_no_entrega_talleres_a_quien_no_puede_verlos(): void
    {
        $this->darPermisosASoporte('admin.inicio.ver');
        $this->taller('Mono Branding');

        $this->actingAs($this->crearInterno(ClaveRol::Soporte));

        Livewire::test(InicioBuscador::class)
            ->set('texto', 'Mono')
            ->assertDontSee('Mono Branding')
            ->assertDontSee('Ningún taller coincide');
    }

    // --- Piezas ---------------------------------------------------------------------------

    private function buscador(string $texto): Testable
    {
        $this->actingAs($this->crearInterno());
        $this->contexto()->usarPlataforma();

        return Livewire::test(InicioBuscador::class)->set('texto', $texto);
    }

    private function numeroDe(string $asunto): int
    {
        return (int) Ticket::query()->where('asunto', $asunto)->value('numero');
    }
}
