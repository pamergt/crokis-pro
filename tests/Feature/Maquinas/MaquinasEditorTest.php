<?php

namespace Tests\Feature\Maquinas;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Maquinas\Editor;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Services\Produccion\TiposDeMaquina;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Máquinas y capacidad → agregar, editar y eliminar una máquina.
 */
class MaquinasEditorTest extends TestCase
{
    use CreaMaquinas;

    private Taller $taller;

    private Usuario $gerente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');

        // Las seis técnicas existen en el catálogo de la plataforma.
        foreach (['serigrafia', 'bordado', 'dtf', 'sublimacion', 'vinil', 'laser'] as $clave) {
            $this->tecnica($clave);
        }

        $this->taller = $this->crearTaller();
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
    }

    // --- Agregar --------------------------------------------------------------

    public function test_una_maquina_nueva_arranca_con_la_primera_tecnica_y_su_primer_tipo(): void
    {
        $this->nueva()
            ->assertSet('uuid', null)
            ->assertSet('tecnica', 'serigrafia')
            ->assertSet('tipo', 'Pulpo automático')
            ->assertSet('cantidad', 1)
            ->assertSet('estado', 'activa')
            ->assertSet('etiquetas', ['Estaciones', 'Colores por pasada', 'Área de impresión', 'Marcos disponibles'])
            ->assertSee('Agregar máquina')
            ->assertSee('— pzas / semana');
    }

    public function test_agregar_guarda_la_maquina_con_nombre_derivado_capacidad_y_bitacora(): void
    {
        $this->nueva()
            ->set('piezas', '180')
            ->set('horas', '40')
            ->set('cantidad', 1)
            ->set('valores.0', '8')
            ->set('valores.2', '35 × 45 cm')
            ->assertSee('7,200 pzas / semana')
            ->assertSee('Suma 7,200 piezas a tu capacidad semanal declarada de serigrafía.')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.maquinas'));

        $maquina = Maquina::query()->sole();

        $this->assertSame($this->taller->id, $maquina->taller_id);
        $this->assertSame('Pulpo automático', $maquina->nombre);
        $this->assertSame('Pulpo automático', $maquina->nombre_corto);
        $this->assertSame('Pulpo automático', $maquina->tipo);
        $this->assertTrue($maquina->activa);
        $this->assertSame(7_200, $maquina->capacidadSemanal());
        $this->assertSame([['Estaciones', '8'], ['Colores por pasada', ''], ['Área de impresión', '35 × 45 cm'], ['Marcos disponibles', '']], $maquina->especificaciones);
        $this->assertNotEmpty($maquina->uuid);

        // La técnica ya tiene su capacidad declarada: lo que suman sus máquinas, redondeado a 50.
        $this->assertSame(7_200, CapacidadTecnica::query()->sole()->declarada_piezas_semana);

        $registro = RegistroAuditoria::query()->where('evento', 'maquina.creada')->sole();
        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($this->gerente->id, $registro->usuario_id);
        $this->assertSame($this->taller->id, $registro->taller_id);
        $this->assertSame($maquina->id, $registro->sujeto_id);
    }

    public function test_dos_maquinas_del_mismo_tipo_se_numeran(): void
    {
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo automático']);

        $this->nueva()->set('piezas', '100')->set('horas', '10')->call('guardar')->assertHasNoErrors();
        $this->nueva()->set('piezas', '100')->set('horas', '10')->call('guardar')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['Pulpo automático', 'Pulpo automático 2', 'Pulpo automático 3'],
            Maquina::query()->pluck('nombre')->all(),
        );
    }

    public function test_cambiar_el_area_cambia_la_lista_de_maquinas_y_las_especificaciones(): void
    {
        $this->nueva()
            ->set('valores.2', '35 × 45 cm')
            ->set('tecnica', 'bordado')
            ->assertSet('tipo', 'Bordadora industrial')
            ->assertSet('etiquetas', ['Cabezales', 'Hilos por cabezal', 'Área de bordado', 'Velocidad'])
            ->assertSet('valores', ['', '', '', ''])
            ->assertSee('Bordadora industrial')
            ->assertSee('Bordadora doméstica')
            ->assertDontSee('Pulpo manual')
            ->assertDispatched('subtitulo', texto: 'Bordado')
            ->set('tipo', 'Bordadora doméstica')
            ->assertSet('etiquetas', ['Cabezales', 'Hilos por cabezal', 'Área de bordado', 'Velocidad']);
    }

    public function test_al_cambiar_de_tipo_se_conserva_lo_escrito_en_las_especificaciones_que_siguen(): void
    {
        $this->nueva()
            ->set('valores.2', '35 × 45 cm')
            ->set('tipo', 'Pulpo manual')
            ->assertSet('etiquetas', ['Estaciones', 'Colores por pasada', 'Área de impresión', 'Operarios'])
            ->assertSet('valores', ['', '', '35 × 45 cm', '']);
    }

    public function test_cada_area_ofrece_sus_tipos_y_todos_terminan_en_otra(): void
    {
        $esperados = [
            'serigrafia' => ['Pulpo automático', 'Pulpo manual', 'Mesa de impresión plana', 'Insoladora de marcos', 'Otra'],
            'bordado' => ['Bordadora industrial', 'Bordadora doméstica', 'Otra'],
            'dtf' => ['Plotter DTF', 'Prensa de calor plana', 'Prensa de calor para gorras', 'Otra'],
            'sublimacion' => ['Impresora de sublimación', 'Prensa de tazas', 'Horno de sublimación', 'Otra'],
            'vinil' => ['Plotter de corte', 'Prensa de calor plana', 'Otra'],
            'laser' => ['Láser CO2', 'Láser de fibra', 'Otra'],
        ];

        foreach ($esperados as $clave => $tipos) {
            $this->assertSame($tipos, TiposDeMaquina::tiposDe($clave));
        }
    }

    public function test_otra_pide_un_nombre_libre_y_lo_guarda_como_tipo_y_nombre(): void
    {
        $this->nueva()
            ->set('tecnica', 'laser')
            ->set('tipo', 'Otra')
            ->assertSee('¿Cuál es?')
            ->set('piezas', '30')
            ->set('horas', '20')
            ->call('guardar')
            ->assertHasErrors(['otra' => 'required'])
            ->assertSee('Escribí el nombre de la máquina.')
            ->set('otra', 'Otra')
            ->call('guardar')
            ->assertHasErrors(['otra' => 'not_in'])
            ->set('otra', '  Grabadora de cristal ')
            ->call('guardar')
            ->assertHasNoErrors();

        $maquina = Maquina::query()->sole();

        $this->assertSame('Grabadora de cristal', $maquina->nombre);
        $this->assertSame('Grabadora de cristal', $maquina->tipo);
    }

    public function test_valida_cantidad_rendimiento_y_horas(): void
    {
        $this->nueva()
            ->set('piezas', '')
            ->set('horas', '')
            ->call('guardar')
            ->assertHasErrors(['piezas' => 'required', 'horas' => 'required'])
            ->assertSee('Poné cuántas piezas por hora saca.')
            ->set('piezas', '1.5')
            ->set('horas', '169')
            ->call('guardar')
            ->assertHasErrors(['piezas' => 'integer', 'horas' => 'max'])
            ->assertSee('Una semana tiene 168 horas como máximo.')
            ->set('piezas', '0')
            ->set('horas', '0')
            ->call('guardar')
            ->assertHasErrors(['piezas' => 'min', 'horas' => 'min'])
            ->set('piezas', '10')
            ->set('horas', '168')
            ->set('valores.0', str_repeat('a', 61))
            ->call('guardar')
            ->assertHasErrors(['valores.0' => 'max'])
            ->set('valores.0', '8')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(168, Maquina::query()->sole()->horas_por_semana);
    }

    public function test_la_cantidad_baja_hasta_uno_y_sube_hasta_noventa_y_nueve(): void
    {
        $this->nueva()
            ->call('cambiarCantidad', -1)->assertSet('cantidad', 1)
            ->call('cambiarCantidad', 1)->call('cambiarCantidad', 1)->assertSet('cantidad', 3)
            ->call('cambiarCantidad', -5)->assertSet('cantidad', 2)
            ->set('cantidad', 99)
            ->call('cambiarCantidad', 1)->assertSet('cantidad', 99);
    }

    public function test_un_area_o_tipo_que_no_es_de_la_lista_se_rechaza(): void
    {
        $this->nueva()
            ->set('piezas', '10')->set('horas', '10')
            ->set('tipo', 'Pulpo inventado')
            ->assertSet('tipo', 'Pulpo automático')
            ->set('tecnica', 'confeccion')
            ->assertSet('tecnica', 'serigrafia');

        $this->assertSame(0, Maquina::query()->count());
    }

    public function test_el_estado_en_mantenimiento_guarda_desde_cuando_y_el_motivo(): void
    {
        $this->nueva()
            ->set('piezas', '10')->set('horas', '10')
            ->set('estado', 'mantenimiento')
            ->assertSee('¿Por qué está parada?')
            ->set('nota', 'esperando lente')
            ->call('guardar')
            ->assertHasNoErrors();

        $maquina = Maquina::query()->sole();

        $this->assertFalse($maquina->activa);
        $this->assertSame('2026-09-09', $maquina->mantenimiento_desde->toDateString());
        $this->assertSame('esperando lente', $maquina->nota_mantenimiento);
    }

    public function test_el_plan_limita_las_unidades_de_maquinas(): void
    {
        $plan = Plan::query()->create(['clave' => 'chico', 'nombre' => 'Plan chico', 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0, 'limite_maquinas' => 3]);
        $taller = $this->crearTaller(plan: $plan);
        $dueno = $this->duenoDe($taller);
        $this->maquina($taller, 'serigrafia', ['cantidad' => 2]);

        $this->trabajarEn($taller, $dueno);

        Livewire::test(Editor::class)
            ->set('piezas', '10')->set('horas', '10')
            ->set('cantidad', 2)
            ->call('guardar')
            ->assertHasErrors('cantidad')
            ->assertSee('Tu plan permite hasta 3 máquinas. Mejorá tu plan para agregar más.')
            ->set('cantidad', 1)
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame(2, Maquina::query()->count());
    }

    // --- Editar ---------------------------------------------------------------

    public function test_editar_carga_los_datos_de_la_maquina(): void
    {
        $maquina = $this->maquina($this->taller, 'dtf', [
            'nombre' => 'Prensa de calor 40 × 60', 'tipo' => 'Prensa de calor plana', 'cantidad' => 2,
            'piezas_por_hora' => 60, 'horas_por_semana' => 36, 'especificaciones' => [['Área de prensa', '40 × 60 cm'], ['Temperatura máx.', '230 °C']],
        ]);

        $this->editando($maquina)
            ->assertSet('uuid', $maquina->uuid)
            ->assertSet('tecnica', 'dtf')
            ->assertSet('tipo', 'Prensa de calor plana')
            ->assertSet('cantidad', 2)
            ->assertSet('piezas', '60')
            ->assertSet('horas', '36')
            ->assertSet('etiquetas', ['Área de prensa', 'Temperatura máx.'])
            ->assertSet('valores', ['40 × 60 cm', '230 °C'])
            ->assertSee('Prensa de calor 40 × 60')
            ->assertSee('Guardar cambios')
            ->assertSee('4,320 pzas / semana')
            ->assertSee('2 estaciones para asignar trabajos en paralelo')
            ->assertSee('Arte de hasta 40 × 60 cm por pieza.');
    }

    public function test_editar_una_maquina_con_nombre_libre_la_abre_como_otra(): void
    {
        $maquina = $this->maquina($this->taller, 'laser', ['nombre' => 'Grabadora de cristal', 'tipo' => 'Grabadora de cristal']);

        $this->editando($maquina)
            ->assertSet('tipo', 'Otra')
            ->assertSet('otra', 'Grabadora de cristal')
            ->assertSee('¿Cuál es?');
    }

    public function test_guardar_cambios_actualiza_la_maquina_conserva_el_nombre_y_deja_bitacora(): void
    {
        $maquina = $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo automático 8 colores', 'nombre_corto' => 'Pulpo 8']);

        $this->editando($maquina)
            ->set('piezas', '200')
            ->set('cantidad', 2)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.maquinas'));

        $maquina->refresh();

        $this->assertSame('Pulpo automático 8 colores', $maquina->nombre, 'El nombre solo cambia si cambia el tipo.');
        $this->assertSame('Pulpo 8', $maquina->nombre_corto);
        $this->assertSame(200, $maquina->piezas_por_hora);
        $this->assertSame(2, $maquina->cantidad);

        $registro = RegistroAuditoria::query()->where('evento', 'maquina.editada')->sole();
        $this->assertStringContainsString('unidades', $registro->detalle);
        $this->assertStringContainsString('piezas por hora', $registro->detalle);
    }

    public function test_guardar_sin_cambios_no_deja_bitacora(): void
    {
        $maquina = $this->maquina($this->taller);

        $this->editando($maquina)->call('guardar')->assertHasNoErrors();

        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'maquina.editada')->count());
    }

    public function test_cambiar_de_tipo_renombra_la_maquina(): void
    {
        $maquina = $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo automático 8 colores']);

        $this->editando($maquina)->set('tipo', 'Pulpo manual')->call('guardar')->assertHasNoErrors();

        $this->assertSame('Pulpo manual', $maquina->fresh()->nombre);
    }

    public function test_cambiar_el_estado_desde_el_editor_registra_el_mantenimiento(): void
    {
        $maquina = $this->maquina($this->taller);

        $this->editando($maquina)->set('estado', 'mantenimiento')->set('nota', 'lente')->call('guardar')->assertHasNoErrors();

        $this->assertFalse($maquina->fresh()->activa);
        $this->assertSame('2026-09-09', $maquina->fresh()->mantenimiento_desde->toDateString());

        $this->editando($maquina->fresh())->set('estado', 'activa')->call('guardar')->assertHasNoErrors();

        $this->assertTrue($maquina->fresh()->activa);
        $this->assertNull($maquina->fresh()->mantenimiento_desde);
        $this->assertNull($maquina->fresh()->nota_mantenimiento);
    }

    public function test_el_uuid_de_la_maquina_no_se_puede_cambiar_desde_el_navegador(): void
    {
        $propia = $this->maquina($this->taller);
        $ajena = $this->maquina($this->crearTaller(), 'serigrafia', ['nombre' => 'Ajena']);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->editando($propia)->set('uuid', $ajena->uuid);
    }

    // --- Eliminar -------------------------------------------------------------

    public function test_eliminar_pide_confirmacion_y_hace_borrado_logico_con_bitacora(): void
    {
        $maquina = $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo 8']);
        $this->trabajo($this->taller, $maquina, '2026-09-08', 'terminada');

        $this->editando($maquina)
            ->assertDontSee('Esto no se puede deshacer')
            ->call('pedirEliminar')
            ->assertSet('eliminando', true)
            ->assertSee('«Pulpo 8» deja de contar en tu capacidad y en la agenda.')
            ->call('eliminar')
            ->assertHasNoErrors()
            ->assertRedirect(route('taller.maquinas'));

        $this->assertSoftDeleted($maquina);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'maquina.eliminada')->count());
    }

    public function test_no_se_elimina_una_maquina_con_trabajos_programados_y_se_dice_por_que(): void
    {
        $maquina = $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo 8']);
        $this->trabajo($this->taller, $maquina, '2026-09-09', 'en_curso');
        $this->trabajo($this->taller, $maquina, '2026-09-15', 'pendiente');

        $this->editando($maquina)
            ->call('pedirEliminar')
            ->assertSee('Tiene 2 trabajos programados de hoy en adelante.')
            ->call('eliminar')
            ->assertHasErrors('maquina')
            ->assertSet('eliminando', false)
            ->assertSee('No se puede eliminar «Pulpo 8»: tiene 2 trabajos programados desde hoy.');

        $this->assertNotSoftDeleted($maquina);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'maquina.eliminada')->count());
    }

    public function test_una_maquina_nueva_no_se_puede_eliminar(): void
    {
        $this->nueva()->call('pedirEliminar')->assertNotFound();
    }

    private function nueva(): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::test(Editor::class);
    }

    private function editando(Maquina $maquina): Testable
    {
        $this->trabajarEn($this->taller, $this->gerente);

        return Livewire::test(Editor::class, ['maquina' => $maquina]);
    }
}
