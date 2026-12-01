<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Configuracion\Preferencias;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Comunicacion\PlantillaMensaje;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Rol;
use App\Services\Auditoria\Bitacora;
use App\Services\Taller\ConfiguracionDelTaller;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Configuración → Preferencias.
 */
class ConfiguracionPreferenciasTest extends TestCase
{
    public function test_muestra_las_preferencias_guardadas_y_las_plantillas_base(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Preferencias::class)
            ->assertSet('editando', false)
            ->assertSet('ivaModo', 'incluido')
            ->assertSet('formatoFecha', 'DD/MM/AAAA')
            ->assertSet('formatoNumero', '1,234.56')
            ->assertSet('zonaHoraria', 'America/Guatemala')
            ->assertSet('redondearTotales', false)
            ->assertSet('plantillaActual', 'listo')
            ->assertSet('plantillas.listo', ConfiguracionDelTaller::PLANTILLAS_BASE['listo'][1])
            ->assertSee('GMT-6 · Guatemala')
            ->assertSee('Q 1,234.56 · 18/09/2026')
            ->assertSee('Mensaje de "Listo para entrega"', false)
            ->assertSee('Hola Ana Gómez, tu pedido PD-1042 ya está listo. Podés pasar a recogerlo a Mono Branding');
    }

    public function test_guardar_persiste_las_preferencias_las_plantillas_editadas_y_deja_bitacora(): void
    {
        $taller = $this->crearTaller();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        $this->trabajarEn($taller, $gerente);

        $this->preferenciasEnEdicion()
            ->set('ivaModo', 'separado')
            ->set('formatoFecha', 'D MMM AAAA')
            ->set('formatoNumero', '1.234,56')
            ->set('zonaHoraria', 'America/Panama')
            ->set('redondearTotales', true)
            ->set('plantillas.saldo', 'Hola {cliente}, debés {saldo} del pedido {pedido}.')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('editando', false)
            ->assertSee('Q 1.234,56 · 18 de sep de 2026');

        $taller->refresh();

        $this->assertSame('separado', $taller->iva_modo);
        $this->assertSame('D MMM AAAA', $taller->formato_fecha);
        $this->assertSame('1.234,56', $taller->formato_numero);
        $this->assertSame('America/Panama', $taller->zona_horaria);
        $this->assertTrue($taller->redondear_totales);
        $this->assertSame('GTQ', $taller->moneda);

        // Solo se guarda la plantilla que cambió; las demás siguen con el texto base.
        $plantilla = PlantillaMensaje::query()->where('taller_id', $taller->id)->sole();

        $this->assertSame('saldo', $plantilla->clave);
        $this->assertSame('Recordatorio de saldo', $plantilla->etiqueta);
        $this->assertSame('Hola {cliente}, debés {saldo} del pedido {pedido}.', $plantilla->texto);

        $registro = RegistroAuditoria::query()->where('evento', 'taller.preferencias_actualizadas')->sole();

        $this->assertSame(Bitacora::CATEGORIA_TALLER, $registro->categoria);
        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame($gerente->id, $registro->usuario_id);
        $this->assertSame(['antes' => 'incluido', 'despues' => 'separado'], $registro->datos['iva_modo']);
        $this->assertSame(['Recordatorio de saldo'], $registro->datos['plantillas']['despues']);
    }

    public function test_guardar_sin_cambios_no_escribe_nada(): void
    {
        $taller = $this->crearTaller();

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->preferenciasEnEdicion()->call('guardar')->assertHasNoErrors()->assertSet('editando', false);

        $this->assertSame(0, PlantillaMensaje::query()->where('taller_id', $taller->id)->count());
        $this->assertSame(0, RegistroAuditoria::query()->where('categoria', Bitacora::CATEGORIA_TALLER)->count());
    }

    public function test_guardar_valida_opciones_y_variables_y_abre_la_plantilla_con_error(): void
    {
        $taller = $this->crearTaller();

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->preferenciasEnEdicion()
            ->set('ivaModo', 'exento')
            ->set('formatoFecha', 'MM/DD/AAAA')
            ->set('formatoNumero', '1234')
            ->set('zonaHoraria', 'Europe/Madrid')
            ->set('plantillas.confirmado', 'Hola {nombre}, gracias por tu pedido.')
            ->set('plantillas.produccion', '   ')
            ->call('guardar')
            ->assertHasErrors(['ivaModo', 'formatoFecha', 'formatoNumero', 'zonaHoraria', 'plantillas.confirmado', 'plantillas.produccion'])
            ->assertSet('editando', true)
            ->assertSet('plantillaActual', 'confirmado')
            ->assertSee('No conocemos la variable {nombre}. Usá las de la lista.')
            ->assertSee('Revisá los campos marcados: hay datos que no podemos guardar así.');

        $this->assertSame('incluido', $taller->refresh()->iva_modo);
        $this->assertSame(0, PlantillaMensaje::query()->where('taller_id', $taller->id)->count());
    }

    public function test_no_se_puede_inventar_una_plantilla_ni_guardar_las_de_otro_taller(): void
    {
        $propio = $this->crearTaller();
        $ajeno = $this->crearTaller();
        PlantillaMensaje::query()->create(['taller_id' => $ajeno->id, 'clave' => 'listo', 'etiqueta' => 'Listo para entrega', 'texto' => 'Texto del otro taller']);

        $this->trabajarEn($propio, $this->duenoDe($propio));

        Livewire::test(Preferencias::class)->assertDontSee('Texto del otro taller');

        $this->preferenciasEnEdicion()
            ->set('plantillas.promocion', 'Hola {cliente}, tenemos oferta.')
            ->call('guardar')
            ->assertHasErrors('plantillas');

        $this->preferenciasEnEdicion()
            ->set('plantillas.listo', 'Hola {cliente}, pasá por tu pedido {pedido}.')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->contexto()->usarPlataforma();

        $this->assertSame('Texto del otro taller', PlantillaMensaje::query()->where('taller_id', $ajeno->id)->sole()->texto);
        $this->assertSame('Hola {cliente}, pasá por tu pedido {pedido}.', PlantillaMensaje::query()->where('taller_id', $propio->id)->sole()->texto);
    }

    public function test_quien_no_tiene_permiso_de_editar_no_puede_guardar(): void
    {
        $taller = $this->crearTaller();
        $rol = Rol::porClave(ClaveRol::Gerente);
        $rol->sincronizarPermisos($rol->permisos()->where('clave', '!=', 'taller.editar')->pluck('seguridad.permisos.id')->all());

        $this->trabajarEn($taller, $this->crearMiembro($taller, ClaveRol::Gerente));

        Livewire::test(Preferencias::class)->assertOk()->call('editar')->assertForbidden();
        Livewire::test(Preferencias::class)->set('ivaModo', 'sin_iva')->call('guardar')->assertForbidden();

        $this->assertSame('incluido', $taller->refresh()->iva_modo);
    }

    // --- Ayudas -------------------------------------------------------------

    /**
     * Como en una petición real, el taller llega leído de la base, con sus valores por defecto.
     */
    protected function crearTaller(array $atributos = [], ?Plan $plan = null): Taller
    {
        return parent::crearTaller($atributos, $plan)->refresh();
    }

    private function preferenciasEnEdicion(): Testable
    {
        return Livewire::test(Preferencias::class)->call('editar')->assertSet('editando', true);
    }
}
