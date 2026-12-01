<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Livewire\Admin\Configuracion\Flags;
use App\Models\Plataforma\FeatureFlag;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Services\Plataforma\Configuracion\FeatureFlags;
use Illuminate\Support\Str;

class ConfiguracionFlagsTest extends PruebaDeConfiguracionAdmin
{
    private function flag(string $clave): FeatureFlag
    {
        return FeatureFlag::query()->where('clave', $clave)->firstOrFail();
    }

    // --- La pantalla ----------------------------------------------------------

    public function test_lista_las_funciones_con_su_estado_y_alcance(): void
    {
        $this->pantalla(Flags::class)
            ->assertSee('3 de 6 funciones están encendidas.')
            ->assertSeeInOrder(['Cálculo automático de capacidad', 'produccion.capacidad_auto', 'Encendida', 'Todos los talleres'])
            ->assertSee('Talleres nuevos')
            ->assertSee('Apagada')
            ->assertSee('Solo un super-admin puede cambiar la configuración global.');
    }

    public function test_la_busqueda_mira_etiqueta_clave_y_descripcion(): void
    {
        $this->pantalla(Flags::class)
            ->set('busqueda', 'reportes.v2')->assertSee('Reportes v2')->assertDontSee('Onboarding guiado')
            ->set('busqueda', 'WHATSAPP')->assertSee('Avisos por WhatsApp')->assertDontSee('Reportes v2')
            ->set('busqueda', 'logo del taller')->assertSee('Cotizaciones en PDF')
            ->set('busqueda', 'zzz')->assertSee('Ninguna función coincide')
            ->set('busqueda', '')->assertSee('Reportes v2');
    }

    public function test_encender_y_apagar_se_aplica_al_guardar_y_deja_bitacora(): void
    {
        $pantalla = $this->pantalla(Flags::class)
            ->call('editar')
            ->call('alternar', 'avisos.whatsapp')
            ->call('alternar', 'reportes.v2')
            ->assertSee('3 de 6 funciones están encendidas.');

        $this->assertFalse($this->flag('avisos.whatsapp')->encendido);

        $pantalla->call('guardar')->assertSet('editando', false);

        $this->assertTrue($this->flag('avisos.whatsapp')->encendido);
        $this->assertFalse($this->flag('reportes.v2')->encendido);

        $registros = $this->bitacora('configuracion.flag');

        $this->assertSame(['Apagó la función «Reportes v2»', 'Encendió la función «Avisos por WhatsApp»'], $registros->pluck('descripcion')->sort()->values()->all());
        $this->assertSame('avisos.whatsapp', $registros->firstWhere('descripcion', 'Encendió la función «Avisos por WhatsApp»')->datos['clave']);
        $this->assertSame('interno', $registros->first()->categoria);
    }

    public function test_cancelar_descarta_los_cambios_y_guardar_sin_cambios_no_deja_bitacora(): void
    {
        $this->pantalla(Flags::class)->call('editar')->call('alternar', 'avisos.whatsapp')->call('cancelar')->assertSet('encendidos.avisos\.whatsapp', false);
        $this->pantalla(Flags::class)->call('editar')->call('guardar');

        $this->assertFalse($this->flag('avisos.whatsapp')->encendido);
        $this->assertCount(0, $this->bitacora('configuracion.flag'));
    }

    public function test_sin_editar_no_se_cambia_nada(): void
    {
        $this->pantalla(Flags::class)->call('alternar', 'avisos.whatsapp')->call('abrirAlcance', 'avisos.whatsapp')->assertSet('modal', null);

        $this->assertFalse($this->flag('avisos.whatsapp')->encendido);
    }

    // --- Alcance ----------------------------------------------------------------

    public function test_el_alcance_por_planes_se_elige_en_su_ventana(): void
    {
        $this->pantalla(Flags::class)
            ->call('editar')
            ->call('abrirAlcance', 'reportes.v2')
            ->assertSet('modal', 'alcance')
            ->assertSet('alcance', 'todos')
            ->assertSee('Solo equipo interno')
            ->set('alcance', 'planes')
            ->assertSee('Planes que la reciben')
            ->set('planes', ['pro', 'multi'])
            ->call('guardarAlcance')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSee('Planes: Crokis Pro · Taller, Crokis Pro · Multitaller');

        $flag = $this->flag('reportes.v2');

        $this->assertSame('planes', $flag->alcance);
        $this->assertSame(['pro', 'multi'], $flag->planes()->orderBy('orden')->pluck('clave')->all());
        $this->assertSame('Planes: Crokis Pro · Taller, Crokis Pro · Multitaller', $flag->alcance_descripcion);
        $this->assertSame('Cambió el alcance de la función «Reportes v2»', $this->bitacora('configuracion.flag')->sole()->descripcion);
    }

    public function test_el_alcance_por_talleres_busca_agrega_y_quita_talleres(): void
    {
        $uno = $this->crearTaller(['nombre' => 'Serigrafía El Quetzal']);
        $dos = $this->crearTaller(['nombre' => 'Bordados La Antigua']);
        $this->crearTaller(['nombre' => 'Otra Empresa']);

        $this->pantalla(Flags::class)
            ->call('editar')
            ->call('abrirAlcance', 'reportes.v2')
            ->set('alcance', 'talleres')
            ->set('buscarTaller', 'quetzal')
            ->assertSee('Serigrafía El Quetzal')
            ->assertDontSee('Bordados La Antigua')
            ->call('agregarTaller', $uno->uuid)
            ->assertSet('talleres', [$uno->uuid])
            ->assertSet('buscarTaller', '')
            ->set('buscarTaller', 'bordados')
            ->call('agregarTaller', $dos->uuid)
            ->call('agregarTaller', $dos->uuid)
            ->call('quitarTaller', $uno->uuid)
            ->assertSet('talleres', [$dos->uuid])
            ->call('agregarTaller', $uno->uuid)
            ->call('guardarAlcance')
            ->assertHasNoErrors()
            ->assertSee('2 talleres en prueba');

        $flag = $this->flag('reportes.v2');

        $this->assertSame('talleres', $flag->alcance);
        $this->assertEqualsCanonicalizing([$uno->getKey(), $dos->getKey()], $flag->talleres()->pluck('plataforma.talleres.id')->all());
    }

    public function test_el_alcance_exige_planes_o_talleres_segun_el_modo_y_rechaza_lo_que_no_existe(): void
    {
        $pantalla = $this->pantalla(Flags::class)->call('editar')->call('abrirAlcance', 'reportes.v2');

        $pantalla->set('alcance', 'planes')->set('planes', [])->call('guardarAlcance')->assertHasErrors('planes')->assertSee('Elegí al menos un plan de la lista.');
        $pantalla->set('planes', ['no-existe'])->call('guardarAlcance')->assertHasErrors('planes');
        $pantalla->set('alcance', 'talleres')->set('talleres', [])->call('guardarAlcance')->assertHasErrors('talleres');
        $pantalla->set('talleres', ['no-es-un-uuid', (string) Str::uuid()])->call('guardarAlcance')->assertHasErrors('talleres');
        $pantalla->set('alcance', 'cualquiera')->call('guardarAlcance')->assertHasErrors('alcance');

        $this->assertSame('todos', $this->flag('reportes.v2')->alcance);
        $this->assertCount(0, $this->bitacora('configuracion.flag'));
    }

    public function test_cambiar_de_modo_vacia_las_listas_del_modo_anterior(): void
    {
        $taller = $this->crearTaller();
        $flag = $this->flag('cuenta.multitaller');
        $flag->talleres()->sync([$taller->getKey()]);

        $this->pantalla(Flags::class)
            ->call('editar')
            ->call('abrirAlcance', 'cuenta.multitaller')
            ->assertSet('talleres', [$taller->uuid])
            ->set('alcance', 'interno')
            ->call('guardarAlcance');

        $this->assertSame('interno', $flag->refresh()->alcance);
        $this->assertSame('Solo equipo interno', $flag->alcance_descripcion);
        $this->assertSame(0, $flag->talleres()->count());
    }

    // --- FeatureFlags::activa -----------------------------------------------------

    public function test_activa_una_funcion_apagada_o_inexistente_es_falsa_para_todos(): void
    {
        $taller = $this->crearTaller();
        $flags = app(FeatureFlags::class);

        $this->assertFalse($flags->activa('avisos.whatsapp', $taller));
        $this->assertFalse($flags->activa('avisos.whatsapp'));
        $this->assertFalse($flags->activa('no.existe', $taller));

        // Apagada gana sobre cualquier alcance.
        $this->flag('avisos.whatsapp')->forceFill(['alcance' => 'todos'])->save();
        FeatureFlags::olvidar();
        $this->assertFalse($flags->activa('avisos.whatsapp', $taller));
    }

    public function test_activa_para_todos_los_talleres(): void
    {
        $this->assertTrue(app(FeatureFlags::class)->activa('reportes.v2', $this->crearTaller()));
        $this->assertTrue(app(FeatureFlags::class)->activa('reportes.v2'));
    }

    public function test_activa_por_planes_mira_el_plan_vigente_del_taller(): void
    {
        $pro = Plan::query()->where('clave', 'pro')->firstOrFail();
        $conPro = $this->crearTaller(plan: $pro);
        $conOtro = $this->crearTaller();

        $this->flag('reportes.v2')->forceFill(['alcance' => 'planes'])->save();
        $this->flag('reportes.v2')->planes()->sync([$pro->getKey()]);
        FeatureFlags::olvidar();

        $flags = app(FeatureFlags::class);

        $this->assertTrue($flags->activa('reportes.v2', $conPro));
        $this->assertFalse($flags->activa('reportes.v2', $conOtro));
        $this->assertFalse($flags->activa('reportes.v2'));

        // Si el taller cambia de plan, deja de verla: solo cuenta la suscripción vigente.
        Suscripcion::query()->where('taller_id', $conPro->getKey())->update(['vigente' => false]);
        Suscripcion::query()->create(['taller_id' => $conPro->getKey(), 'plan_id' => Plan::query()->where('clave', 'gratis')->value('id'), 'ciclo' => 'sin_cobro', 'estado' => 'al_dia', 'inicia_el' => now()]);

        $this->assertFalse($flags->activa('reportes.v2', $conPro));
    }

    public function test_activa_por_talleres_mira_la_lista_elegida(): void
    {
        $elegido = $this->crearTaller();
        $otro = $this->crearTaller();

        $this->flag('cuenta.multitaller')->forceFill(['encendido' => true])->save();
        $this->flag('cuenta.multitaller')->talleres()->sync([$elegido->getKey()]);
        FeatureFlags::olvidar();

        $flags = app(FeatureFlags::class);

        $this->assertTrue($flags->activa('cuenta.multitaller', $elegido));
        $this->assertFalse($flags->activa('cuenta.multitaller', $otro));
        $this->assertFalse($flags->activa('cuenta.multitaller'));
    }

    public function test_activa_para_talleres_nuevos_cuenta_treinta_dias_desde_el_alta(): void
    {
        $nuevo = $this->crearTaller();
        $viejo = $this->crearTaller();
        Taller::query()->whereKey($viejo->getKey())->update(['created_at' => now()->subDays(31)]);
        $limite = $this->crearTaller();
        Taller::query()->whereKey($limite->getKey())->update(['created_at' => now()->subDays(29)]);

        $flags = app(FeatureFlags::class);

        $this->assertTrue($flags->activa('onboarding.guiado', $nuevo->refresh()));
        $this->assertTrue($flags->activa('onboarding.guiado', $limite->refresh()));
        $this->assertFalse($flags->activa('onboarding.guiado', $viejo->refresh()));
        $this->assertFalse($flags->activa('onboarding.guiado'));
    }

    public function test_activa_para_el_equipo_interno_es_falsa_para_cualquier_taller(): void
    {
        $this->flag('ventas.cotizaciones_pdf')->forceFill(['encendido' => true])->save();
        FeatureFlags::olvidar();

        $flags = app(FeatureFlags::class);

        $this->assertFalse($flags->activa('ventas.cotizaciones_pdf', $this->crearTaller()));
        $this->assertTrue($flags->activa('ventas.cotizaciones_pdf'));
    }

    public function test_los_cambios_del_panel_llegan_a_quien_consulta_aunque_haya_cache(): void
    {
        $taller = $this->crearTaller();
        $flags = app(FeatureFlags::class);

        $this->assertFalse($flags->activa('avisos.whatsapp', $taller));

        $this->pantalla(Flags::class)->call('editar')->call('alternar', 'avisos.whatsapp')->call('guardar');
        $this->assertTrue($flags->activa('avisos.whatsapp', $taller));

        $this->pantalla(Flags::class)->call('editar')->call('abrirAlcance', 'avisos.whatsapp')->set('alcance', 'interno')->call('guardarAlcance');
        $this->assertFalse($flags->activa('avisos.whatsapp', $taller));
    }
}
