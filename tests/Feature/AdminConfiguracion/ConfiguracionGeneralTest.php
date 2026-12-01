<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Livewire\Admin\Configuracion\General;
use App\Models\Plataforma\Ajuste;
use App\Services\Plataforma\Configuracion\Ajustes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ConfiguracionGeneralTest extends PruebaDeConfiguracionAdmin
{
    public function test_muestra_lo_guardado_en_solo_lectura(): void
    {
        $this->pantalla(General::class)
            ->assertSet('editando', false)
            ->assertSet('nombre', 'Crokis')
            ->assertSet('telefono', '2245 8890')
            ->assertSet('correoGeneral', 'hola@crokis.com')
            ->assertSet('correoSoporte', 'soporte@crokis.com')
            ->assertSee('Solo un super-admin puede cambiar la configuración global.')
            ->assertSee('Es el que ven los talleres en su pantalla de Ayuda y al pie de los correos.')
            ->assertDontSee('Estás editando ajustes globales');
    }

    public function test_editar_avisa_a_cuantos_talleres_alcanza_y_guardar_aplica(): void
    {
        $this->crearTaller();
        $this->crearTaller();

        $pantalla = $this->pantalla(General::class)
            ->call('editar')
            ->assertSet('editando', true)
            ->assertSee('Estás editando ajustes globales: aplican a todos los talleres.')
            ->assertSee('Cuidado: estos ajustes afectan a los 2 talleres de la plataforma.');

        $pantalla
            ->set('nombre', '  Crokis Guatemala ')
            ->set('telefono', '2245 0000')
            ->set('correoSoporte', 'Ayuda@Crokis.com')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', false)
            ->assertSet('nombre', 'Crokis Guatemala')
            ->assertSet('correoSoporte', 'ayuda@crokis.com');

        $ajustes = app(Ajustes::class);

        $this->assertSame('Crokis Guatemala', $ajustes->get(Ajustes::NOMBRE_PLATAFORMA));
        $this->assertSame('2245 0000', $ajustes->get(Ajustes::TELEFONO_SOPORTE));
        $this->assertSame('ayuda@crokis.com', $ajustes->get(Ajustes::CORREO_SOPORTE));
        $this->assertSame('hola@crokis.com', $ajustes->get(Ajustes::CORREO_GENERAL));
    }

    public function test_cada_guardado_deja_su_entrada_en_la_bitacora_con_lo_que_cambio(): void
    {
        $this->pantalla(General::class)->call('editar')->set('nombre', 'Crokis Pro')->set('correoGeneral', 'info@crokis.com')->call('guardar');

        $registro = $this->bitacora('configuracion.general')->sole();

        $this->assertSame('interno', $registro->categoria);
        $this->assertSame($this->admin->getKey(), $registro->usuario_id);
        $this->assertSame('Cambió: nombre de la plataforma, correo general.', $registro->detalle);
        $this->assertEquals(['nombre_plataforma' => 'Crokis', 'correo_general' => 'hola@crokis.com'], $registro->datos['antes']);
        $this->assertEquals(['nombre_plataforma' => 'Crokis Pro', 'correo_general' => 'info@crokis.com'], $registro->datos['despues']);
    }

    public function test_guardar_sin_cambios_no_deja_bitacora(): void
    {
        $this->pantalla(General::class)->call('editar')->call('guardar')->assertSet('editando', false);

        $this->assertCount(0, $this->bitacora('configuracion.general'));
    }

    public function test_cancelar_descarta_lo_escrito(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('nombre', 'Otro nombre')
            ->call('cancelar')
            ->assertSet('editando', false)
            ->assertSet('nombre', 'Crokis');

        $this->assertSame('Crokis', app(Ajustes::class)->get(Ajustes::NOMBRE_PLATAFORMA));
    }

    public function test_sin_editar_no_se_guarda_nada(): void
    {
        $this->pantalla(General::class)->set('nombre', 'Colado')->call('guardar');

        $this->assertSame('Crokis', app(Ajustes::class)->get(Ajustes::NOMBRE_PLATAFORMA));
        $this->assertCount(0, $this->bitacora('configuracion.general'));
    }

    public function test_valida_cada_campo_y_no_guarda_nada_si_alguno_falla(): void
    {
        $this->pantalla(General::class)
            ->call('editar')
            ->set('nombre', '')
            ->set('telefono', 'llamame')
            ->set('correoGeneral', 'sin-arroba')
            ->set('correoSoporte', str_repeat('a', 200).'@crokis.com')
            ->call('guardar')
            ->assertHasErrors(['nombre' => 'required', 'telefono' => 'regex', 'correoGeneral' => 'email', 'correoSoporte' => 'max'])
            ->assertSee('Poné el nombre de la plataforma.')
            ->assertSee('Ese teléfono no se ve bien. Revisalo.')
            ->assertSet('editando', true);

        $this->assertSame('Crokis', app(Ajustes::class)->get(Ajustes::NOMBRE_PLATAFORMA));
        $this->assertCount(0, $this->bitacora('configuracion.general'));
    }

    public function test_el_logo_se_sube_se_guarda_y_reemplaza_al_anterior(): void
    {
        Storage::fake('public');

        $this->pantalla(General::class)
            ->call('editar')
            ->set('logo', UploadedFile::fake()->image('logo.png', 200, 200))
            ->call('guardar')
            ->assertHasNoErrors();

        $primero = app(Ajustes::class)->get(Ajustes::LOGO_RUTA);

        $this->assertIsString($primero);
        Storage::disk('public')->assertExists($primero);
        $this->assertStringContainsString('Cambió: logo.', (string) $this->bitacora('configuracion.general')->sole()->detalle);

        $this->pantalla(General::class)
            ->call('editar')
            ->set('logo', UploadedFile::fake()->image('nuevo.jpg', 200, 200))
            ->call('guardar');

        $segundo = app(Ajustes::class)->get(Ajustes::LOGO_RUTA);

        $this->assertNotSame($primero, $segundo);
        Storage::disk('public')->assertExists($segundo);
        Storage::disk('public')->assertMissing($primero);
    }

    public function test_un_archivo_que_no_es_imagen_se_descarta(): void
    {
        Storage::fake('public');

        $this->pantalla(General::class)
            ->call('editar')
            ->set('logo', UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'))
            ->assertHasErrors('logo')
            ->assertSet('logo', null);

        $this->assertNull(app(Ajustes::class)->get(Ajustes::LOGO_RUTA));
    }

    public function test_un_logo_no_se_sube_sin_estar_editando(): void
    {
        Storage::fake('public');

        $this->pantalla(General::class)
            ->set('logo', UploadedFile::fake()->image('logo.png'))
            ->assertSet('logo', null);
    }

    public function test_la_busqueda_deja_a_la_vista_los_ajustes_que_coinciden(): void
    {
        $this->pantalla(General::class)
            ->set('busqueda', 'correo')
            ->assertSee('Correo general')->assertSee('Correo de soporte')
            ->assertDontSee('Nombre de la plataforma')->assertDontSee('Teléfono de soporte')->assertDontSee('Logo de la plataforma')
            ->set('busqueda', '2245')->assertSee('Teléfono de soporte')->assertDontSee('Correo general')
            ->set('busqueda', 'logo')->assertSee('Logo de la plataforma')->assertDontSee('Teléfono de soporte')
            ->set('busqueda', 'zzz')->assertSee('Ningún ajuste coincide')
            ->set('busqueda', '')->assertSee('Nombre de la plataforma')->assertSee('Logo de la plataforma');
    }

    public function test_ajustes_lee_de_la_cache_se_invalida_al_escribir_y_cae_al_valor_por_defecto(): void
    {
        $ajustes = app(Ajustes::class);

        $this->assertSame('soporte@crokis.com', $ajustes->get(Ajustes::CORREO_SOPORTE));

        // Un cambio directo en la base no se ve hasta que la caché se invalida…
        Ajuste::query()->whereKey(Ajustes::CORREO_SOPORTE)->update(['valor' => json_encode('otro@crokis.com')]);
        $this->assertSame('soporte@crokis.com', $ajustes->get(Ajustes::CORREO_SOPORTE));

        // …y escribir por el servicio la vacía.
        $ajustes->escribir([Ajustes::CORREO_SOPORTE => 'nuevo@crokis.com']);
        $this->assertSame('nuevo@crokis.com', $ajustes->get(Ajustes::CORREO_SOPORTE));

        // Sin ajuste (o vacío) vale el valor por defecto que pide quien lee.
        $this->assertNull($ajustes->get('no_existe'));
        $this->assertSame('hola@crokis.com', $ajustes->get('no_existe', config('crokis.soporte.correo')));

        $ajustes->escribir([Ajustes::TELEFONO_SOPORTE => '']);
        $this->assertSame('sin teléfono', $ajustes->get(Ajustes::TELEFONO_SOPORTE, 'sin teléfono'));
    }
}
