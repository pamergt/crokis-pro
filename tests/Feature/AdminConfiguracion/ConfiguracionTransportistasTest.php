<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Livewire\Admin\Configuracion\Transportistas;
use App\Models\Plataforma\Transportista;

class ConfiguracionTransportistasTest extends PruebaDeConfiguracionAdmin
{
    public function test_lista_los_transportistas_con_su_estado_y_en_cuantos_talleres_se_usan(): void
    {
        $uno = $this->crearTaller();
        $dos = $this->crearTaller();
        $this->envio($uno, 'cargo');
        $this->envio($uno, 'cargo');
        $this->envio($dos, 'cargo');
        $this->envio($uno, 'guatex');

        $this->pantalla(Transportistas::class)
            ->assertSee('5 de 6 transportistas están disponibles para los talleres.')
            ->assertSeeInOrder(['Cargo Expreso', 'CE-', 'Nacional · toda Guatemala · cargoexpreso.com/rastreo', '2 talleres lo usan'])
            ->assertSee('1 taller lo usa')
            ->assertSee('Siempre disponible')
            ->assertSee('Sin prefijo')
            ->assertSee('Oculto')
            ->assertSee('Agregar transportista');
    }

    public function test_la_busqueda_mira_nombre_cobertura_y_prefijo(): void
    {
        $this->pantalla(Transportistas::class)
            ->set('busqueda', 'guatex')->assertSee('Guatex')->assertDontSee('Cargo Expreso')
            ->set('busqueda', 'metropolitana')->assertSee('Moto (Uber / PedidosYa)')->assertDontSee('Guatex')
            ->set('busqueda', 'se-')->assertSee('Servientrega')->assertDontSee('Guatex')
            ->set('busqueda', 'zzz')->assertSee('Ningún transportista coincide')
            ->set('busqueda', '')->assertSee('Cargo Expreso');
    }

    public function test_apagar_y_encender_se_aplica_al_guardar_y_deja_bitacora(): void
    {
        $pantalla = $this->pantalla(Transportistas::class)
            ->call('editar')
            ->call('alternar', 'guatex')
            ->assertSee('4 de 6 transportistas están disponibles')
            ->call('alternar', 'servi')
            ->assertSee('5 de 6 transportistas están disponibles');

        // Mientras no se guarda, la base no cambia ni los talleres lo notan.
        $this->assertSame(['cargo', 'forza', 'guatex', 'moto', 'propio'], Transportista::query()->activos()->pluck('clave')->all());

        $pantalla->call('guardar')->assertSet('editando', false);

        $this->assertSame(['cargo', 'forza', 'moto', 'propio', 'servi'], Transportista::query()->activos()->pluck('clave')->all());

        $registros = $this->bitacora('configuracion.transportista');

        $this->assertSame(['Apagó el transportista «Guatex»', 'Encendió el transportista «Servientrega»'], $registros->pluck('descripcion')->sort()->values()->all());
        $this->assertSame('interno', $registros->first()->categoria);
    }

    public function test_el_mensajero_propio_no_se_apaga_ni_aunque_se_manipule_la_peticion(): void
    {
        $pantalla = $this->pantalla(Transportistas::class)->call('editar')->call('alternar', 'propio');

        $this->assertTrue($pantalla->get('estados')['propio']);

        $pantalla->set('estados.propio', false)->call('guardar')->assertSee('«Mensajero propio del taller» siempre está disponible: no se puede apagar.');

        $this->assertTrue(Transportista::query()->where('clave', 'propio')->value('activo'));
        $this->assertCount(0, $this->bitacora('configuracion.transportista'));
    }

    public function test_apagar_un_transportista_no_toca_los_envios_ya_registrados(): void
    {
        $taller = $this->crearTaller();
        $envio = $this->envio($taller, 'guatex');

        $this->pantalla(Transportistas::class)->call('editar')->call('alternar', 'guatex')->call('guardar');

        $this->assertSame('guatex', $envio->refresh()->transportista()->value('clave'));
    }

    public function test_cancelar_descarta_los_cambios(): void
    {
        $this->pantalla(Transportistas::class)
            ->call('editar')
            ->call('alternar', 'guatex')
            ->call('cancelar')
            ->assertSet('editando', false)
            ->assertSet('estados.guatex', true);

        $this->assertTrue(Transportista::query()->where('clave', 'guatex')->value('activo'));
    }

    public function test_agregar_un_transportista_lo_suma_a_la_lista_global(): void
    {
        $this->pantalla(Transportistas::class)
            ->call('agregar')
            ->assertSet('modal', null)
            ->call('editar')
            ->call('agregar')
            ->assertSet('modal', 'transportista')
            ->assertSee('Agregar transportista')
            ->set('nombre', '  Pronto Express ')
            ->set('cobertura', 'Nacional · cabeceras')
            ->set('prefijo', 'pe-')
            ->set('rastreo', 'pronto.gt/rastreo')
            ->call('guardarTransportista')
            ->assertHasNoErrors()
            ->assertSet('modal', null)
            ->assertSee('Pronto Express')
            ->assertSee('PE-');

        $nuevo = Transportista::query()->where('clave', 'pronto-express')->firstOrFail();

        $this->assertTrue($nuevo->activo);
        $this->assertFalse($nuevo->es_fijo);
        $this->assertFalse($nuevo->es_base);
        $this->assertSame('PE-', $nuevo->prefijo_guia);
        $this->assertSame(6, $nuevo->orden);
        $this->assertContains('pronto-express', Transportista::query()->activos()->pluck('clave')->all());
        $this->assertSame('Agregó el transportista «Pronto Express»', $this->bitacora('configuracion.transportista')->sole()->descripcion);
    }

    public function test_dos_transportistas_con_el_mismo_nombre_reciben_claves_distintas_pero_no_se_permite_repetirlo(): void
    {
        $this->pantalla(Transportistas::class)
            ->call('editar')->call('agregar')
            ->set('nombre', 'guatex')
            ->call('guardarTransportista')
            ->assertHasErrors('nombre')
            ->assertSee('Ya hay un transportista con ese nombre.');

        $this->assertSame(1, Transportista::query()->whereRaw('lower(nombre) = ?', ['guatex'])->count());
    }

    public function test_valida_los_campos_del_transportista(): void
    {
        $this->pantalla(Transportistas::class)
            ->call('editar')->call('agregar')
            ->set('nombre', '')
            ->set('prefijo', 'no vale!')
            ->set('cobertura', str_repeat('a', 121))
            ->call('guardarTransportista')
            ->assertHasErrors(['nombre' => 'required', 'prefijo' => 'regex', 'cobertura' => 'max'])
            ->assertSet('modal', 'transportista');

        $this->assertSame(6, Transportista::query()->count());
    }

    public function test_editar_un_transportista_cambia_sus_datos(): void
    {
        $this->pantalla(Transportistas::class)
            ->call('editar')
            ->call('editarTransportista', 'forza')
            ->assertSet('nombre', 'Forza Delivery')
            ->assertSet('prefijo', 'FZ-')
            ->set('rastreo', 'forza.gt/seguimiento')
            ->set('prefijo', '')
            ->call('guardarTransportista')
            ->assertHasNoErrors()
            ->assertSet('modal', null);

        $forza = Transportista::query()->where('clave', 'forza')->firstOrFail();

        $this->assertSame('forza.gt/seguimiento', $forza->rastreo);
        $this->assertNull($forza->prefijo_guia);
        $this->assertSame('Editó el transportista «Forza Delivery»', $this->bitacora('configuracion.transportista')->sole()->descripcion);
    }

    public function test_un_transportista_que_no_existe_es_404(): void
    {
        $this->pantalla(Transportistas::class)->call('editar')->call('editarTransportista', 'no-existe')->assertNotFound();
    }

    public function test_se_borra_solo_el_que_ningun_envio_usa(): void
    {
        $this->envio($this->crearTaller(), 'forza');

        $pantalla = $this->pantalla(Transportistas::class)->call('editar');

        // Con envíos no se puede.
        $pantalla->call('editarTransportista', 'forza')->assertDontSee('Sí, borrar')->call('eliminar')->assertSee('ya tiene envíos registrados');
        $this->assertSame(1, Transportista::query()->where('clave', 'forza')->count());

        // El fijo, tampoco.
        $pantalla->call('editarTransportista', 'propio')->assertDontSee('Sí, borrar')->call('eliminar')->assertSee('siempre está disponible: no se puede borrar');
        $this->assertSame(1, Transportista::query()->where('clave', 'propio')->count());

        // Uno sin envíos sí.
        $pantalla->call('editarTransportista', 'servi')->assertSee('Sí, borrar')->call('eliminar')->assertSet('modal', null)->assertDontSee('Servientrega');

        $this->assertSame(0, Transportista::query()->where('clave', 'servi')->count());
        $this->assertSame('Borró el transportista «Servientrega»', $this->bitacora('configuracion.transportista')->sole()->descripcion);
    }
}
