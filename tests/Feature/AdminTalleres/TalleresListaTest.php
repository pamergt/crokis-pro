<?php

namespace Tests\Feature\AdminTalleres;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Services\Plataforma\Talleres\ConsultaDeTalleres;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;

/**
 * La lista de talleres ya cargada: con datos, búsqueda, estado, orden,
 * vacía y sin resultados.
 */
class TalleresListaTest extends PruebaDeTalleres
{
    public function test_muestra_cada_taller_con_su_ubicacion_usuarios_plan_estado_alta_y_actividad(): void
    {
        $mono = $this->tallerDe('Mono Branding', [
            'departamento' => 'Guatemala', 'municipio_zona' => 'Zona 9',
            'created_at' => '2023-03-12 10:00:00', 'ultima_actividad_at' => now()->subMinutes(12),
        ], 'pro', 'mensual');
        $this->crearMiembro($mono, ClaveRol::Gerente);
        $this->crearMiembro($mono, ClaveRol::Ventas, EstadoMembresia::Pendiente);

        $this->lista($this->crearInterno())
            ->assertSeeInOrder(['Mono Branding', 'Guatemala · Zona 9', '3', 'Crokis Pro · Taller', 'Activo', '12 mar 2023', 'Hace 12 minutos'])
            ->assertSee('Talleres en Crokis');
    }

    public function test_un_taller_gratis_y_otro_en_prueba_dicen_su_plan(): void
    {
        $this->tallerDe('Rotulación Pérez', [], 'gratis');
        $this->tallerDe('Bordados Xela', [], 'pro', 'prueba');

        $this->lista($this->crearInterno())
            ->assertSee('Plan gratis')
            ->assertSee('Crokis Pro · Taller (prueba 30 días)');
    }

    public function test_la_actividad_se_cuenta_en_minutos_horas_ayer_y_dias_y_sin_ingreso_dice_sin_ingresar(): void
    {
        $this->tallerDe('Uno', ['ultima_actividad_at' => now()->subHours(2)]);
        $this->tallerDe('Dos', ['ultima_actividad_at' => now()->subDay()]);
        $this->tallerDe('Tres', ['ultima_actividad_at' => now()->subDays(21)]);
        $this->tallerPendiente('Cuatro');

        $this->lista($this->crearInterno())
            ->assertSee('Hace 2 horas')
            ->assertSee('Ayer')
            ->assertSee('Hace 21 días')
            ->assertSee('Sin ingresar');
    }

    public function test_solo_un_taller_activo_con_dos_semanas_sin_ingresar_esta_en_riesgo(): void
    {
        $this->tallerDe('Rotulación Pérez', ['ultima_actividad_at' => now()->subDays(21)]);
        $this->tallerDe('Mono Branding', ['ultima_actividad_at' => now()->subDays(13)]);
        $this->tallerDe('Serigrafía La Ceiba', ['estado' => EstadoTaller::Suspendido, 'ultima_actividad_at' => now()->subDays(30)]);

        $filas = collect($this->lista($this->crearInterno())->viewData('listado')->filas)->keyBy('nombre');

        $this->assertTrue($filas['Rotulación Pérez']->enRiesgo);
        $this->assertFalse($filas['Mono Branding']->enRiesgo);
        $this->assertFalse($filas['Serigrafía La Ceiba']->enRiesgo);
    }

    public function test_el_resumen_y_los_chips_cuentan_los_talleres_por_estado(): void
    {
        $this->tallerDe('Uno');
        $this->tallerDe('Dos');
        $this->tallerPendiente('Tres');
        $this->tallerDe('Cuatro', ['estado' => EstadoTaller::Suspendido]);

        $this->lista($this->crearInterno())
            ->assertSee('4 talleres · 2 activos · 1 por activar · 1 suspendido')
            ->assertSeeInOrder(['Todos', '4', 'Activos', '2', 'Invitación pendiente', '1', 'Suspendidos', '1']);
    }

    public function test_los_chips_filtran_por_estado_sin_cambiar_los_conteos(): void
    {
        $this->tallerDe('Mono Branding');
        $this->tallerPendiente('Textiles Mixco');
        $this->tallerDe('Serigrafía La Ceiba', ['estado' => EstadoTaller::Suspendido]);

        $this->lista($this->crearInterno())
            ->set('estado', 'pendiente')
            ->assertSee('Textiles Mixco')
            ->assertDontSee('Mono Branding')
            ->assertDontSee('Serigrafía La Ceiba')
            ->assertSee('Todos')
            ->set('estado', 'suspendido')
            ->assertSee('Serigrafía La Ceiba')
            ->assertDontSee('Textiles Mixco')
            ->set('estado', 'inventado')
            ->assertSee('Mono Branding')
            ->assertSee('Textiles Mixco');
    }

    public function test_busca_por_nombre_ubicacion_nit_y_correo_del_dueno(): void
    {
        $this->tallerDe('Mono Branding', ['departamento' => 'Guatemala', 'municipio_zona' => 'Zona 9', 'nit' => '2841902-6']);
        $xela = $this->tallerDe('Bordados Xela', ['departamento' => 'Quetzaltenango', 'municipio_zona' => 'Centro']);
        $this->duenoDe($xela)->forceFill(['correo' => 'elena@bordadosxela.gt'])->save();

        $lista = $this->lista($this->crearInterno());

        $this->assertSame(['Mono Branding'], $this->nombres($lista->set('busqueda', 'mono')));
        $this->assertSame(['Bordados Xela'], $this->nombres($lista->set('busqueda', 'quetzal')));
        $this->assertSame(['Mono Branding'], $this->nombres($lista->set('busqueda', '2841902')));
        $this->assertSame(['Bordados Xela'], $this->nombres($lista->set('busqueda', 'ELENA@')));
        $this->assertSame([], $this->nombres($lista->set('busqueda', 'nadie')));

        $lista->assertSee('Ningún taller coincide')->assertSee('Probá con otro estado o borrá la búsqueda.');
    }

    public function test_la_busqueda_toma_los_comodines_de_like_como_texto(): void
    {
        $this->tallerDe('Mono Branding');
        $this->tallerDe('Bordados Xela');

        $this->assertSame([], $this->nombres($this->lista($this->crearInterno())->set('busqueda', '%')));
    }

    public function test_ordena_por_ultima_actividad_alta_usuarios_y_nombre(): void
    {
        $zeta = $this->tallerDe('Ñandú Textil', ['ultima_actividad_at' => now()->subDays(3), 'created_at' => '2026-01-01']);
        $abeja = $this->tallerDe('Abeja Estampados', ['ultima_actividad_at' => now()->subHour(), 'created_at' => '2026-03-01']);
        $this->tallerDe('Óscar Bordados', ['ultima_actividad_at' => null, 'created_at' => '2026-02-01']);
        $this->crearMiembro($zeta, ClaveRol::Ventas);
        $this->crearMiembro($zeta, ClaveRol::Operario);

        $lista = $this->lista($this->crearInterno());

        $this->assertSame(['Abeja Estampados', 'Ñandú Textil', 'Óscar Bordados'], $this->nombres($lista), 'Última actividad: la más reciente primero y quien nunca entró al final.');
        $this->assertSame(['Abeja Estampados', 'Óscar Bordados', 'Ñandú Textil'], $this->nombres($lista->set('orden', 'alta')));
        $this->assertSame(['Ñandú Textil', 'Abeja Estampados', 'Óscar Bordados'], $this->nombres($lista->set('orden', 'usuarios')));
        $this->assertSame(['Abeja Estampados', 'Ñandú Textil', 'Óscar Bordados'], $this->nombres($lista->set('orden', 'nombre')), 'La eñe y las tildes ordenan como la letra base.');

        $this->assertSame($abeja->nombre, $this->nombres($lista->set('orden', 'inventado'))[0], 'Un orden desconocido vuelve al de la última actividad.');
    }

    public function test_cuenta_los_usuarios_de_cada_taller_sin_mezclarlos(): void
    {
        $uno = $this->tallerDe('Uno');
        $dos = $this->tallerDe('Dos');
        $this->crearMiembro($uno, ClaveRol::Ventas);
        $this->crearMiembro($uno, ClaveRol::Operario, EstadoMembresia::Desactivado);
        $this->crearMiembro($dos, ClaveRol::Ventas);

        $filas = collect($this->lista($this->crearInterno())->viewData('listado')->filas)->pluck('usuarios', 'nombre');

        $this->assertSame(3, $filas['Uno']);
        $this->assertSame(2, $filas['Dos']);
    }

    public function test_sin_talleres_muestra_el_estado_vacio_y_solo_ofrece_crear_a_quien_puede(): void
    {
        $this->lista($this->crearInterno())
            ->assertSee('Todavía no hay talleres')
            ->assertSee('En Crokis no hay registro abierto')
            ->assertSee('Crear el primer taller')
            ->assertDontSee('Ningún taller coincide');

        $this->lista($this->crearInterno(ClaveRol::Soporte))
            ->assertSee('Todavía no hay talleres')
            ->assertDontSee('Crear el primer taller');
    }

    public function test_muestra_una_pagina_y_ver_mas_trae_otra(): void
    {
        foreach (range(1, 30) as $n) {
            $this->tallerDe(sprintf('Taller %02d', $n), ['created_at' => now()->subDays(40 - $n)]);
        }

        $lista = $this->lista($this->crearInterno())->set('orden', 'nombre');

        $this->assertCount(24, $lista->viewData('listado')->filas);
        $lista->assertSee('Ver más talleres')->assertDontSee('Taller 30');

        $lista->call('verMas');

        $this->assertCount(30, $lista->viewData('listado')->filas);
        $lista->assertDontSee('Ver más talleres')->assertSee('Taller 30');
    }

    public function test_una_busqueda_nueva_vuelve_a_la_primera_pagina(): void
    {
        foreach (range(1, 30) as $n) {
            $this->tallerDe(sprintf('Taller %02d', $n));
        }

        $lista = $this->lista($this->crearInterno())->call('verMas');
        $this->assertSame(48, $lista->get('limite'));

        $lista->set('busqueda', 'Taller');
        $this->assertSame(24, $lista->get('limite'));
    }

    public function test_las_consultas_no_crecen_con_la_cantidad_de_talleres(): void
    {
        $this->tallerDe('Uno', [], 'pro', 'mensual');
        $consulta = app(ConsultaDeTalleres::class);

        $consultas = function () use ($consulta): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $consulta->listar('', 'todos', 'usuarios', 24);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $con1 = $consultas();

        foreach (range(1, 10) as $n) {
            $taller = $this->tallerDe("Taller {$n}", [], 'pro', 'mensual');
            $this->crearMiembro($taller, ClaveRol::Ventas);
        }

        $this->assertSame($con1, $consultas());
    }

    public function test_los_talleres_eliminados_no_aparecen(): void
    {
        $this->tallerDe('Mono Branding');
        $borrado = $this->tallerDe('Taller Borrado');
        $borrado->delete();

        $this->assertSame(['Mono Branding'], $this->nombres($this->lista($this->crearInterno())));
    }

    /**
     * @return list<string> Nombres de los talleres que muestra la lista, en orden.
     */
    private function nombres(Testable $lista): array
    {
        return array_map(static fn ($fila): string => $fila->nombre, $lista->viewData('listado')->filas);
    }
}
