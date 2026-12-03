<?php

namespace Tests\Feature\Catalogo;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Livewire\Taller\Catalogo;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Planes\MoraDelTaller;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Quién puede copiar el catálogo de otra sucursal: gestionarlo en la sucursal
 * actual y poder ver el de otra que sea suya. El botón es solo la comodidad:
 * cada acción lo comprueba de nuevo en el servidor.
 */
class CopiaDeCatalogoAccesoTest extends TestCase
{
    use PreparaCopiaDeCatalogo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararSucursales();
    }

    private function pantalla(Usuario $usuario, ?Taller $taller = null): Testable
    {
        $this->trabajarEn($taller ?? $this->destino, $usuario);

        return Livewire::withoutLazyLoading()->test(Catalogo::class);
    }

    /**
     * Alguien con ese rol en la sucursal de destino y `catalogo.ver` en la de origen, como la persona de las pruebas.
     */
    private function conRolEnElDestino(ClaveRol $rol): Usuario
    {
        $usuario = $this->crearMiembro($this->destino, $rol);
        $this->crearMiembro($this->origen, ClaveRol::Ventas, usuario: $usuario);

        return $usuario;
    }

    public function test_el_dueno_y_el_gerente_ven_el_boton_y_abren_la_ventana(): void
    {
        foreach ([$this->persona, $this->conRolEnElDestino(ClaveRol::Gerente)] as $usuario) {
            $this->pantalla($usuario)
                ->assertSee('Copiar de otra sucursal')
                ->call('abrirCopia')
                ->assertOk()
                ->assertSet('copiando', true)
                ->assertSee('Sucursal de origen')
                ->assertSee('Visión Digital · Centro');
        }
    }

    public function test_ventas_no_ve_el_boton_y_recibe_403_en_las_acciones(): void
    {
        $ventas = $this->conRolEnElDestino(ClaveRol::Ventas);

        $this->pantalla($ventas)
            ->assertDontSee('Copiar de otra sucursal')
            ->call('abrirCopia')
            ->assertForbidden();

        $this->pantalla($ventas)
            ->set('origen', $this->origen->uuid)
            ->assertForbidden();

        $this->pantalla($ventas)->call('copiar')->assertForbidden();

        $this->assertSame(['categorias' => 0, 'servicios' => 0, 'escalas' => 0, 'caracteristicas' => 0], $this->conteos($this->destino));
    }

    public function test_el_operario_no_entra_al_catalogo_ni_puede_copiar(): void
    {
        $operario = $this->conRolEnElDestino(ClaveRol::Operario);

        $this->trabajarEn($this->destino, $operario);

        Livewire::withoutLazyLoading()->test(Catalogo::class)->assertForbidden();
        $this->assertSame(0, $this->conteos($this->destino)['servicios']);
    }

    public function test_el_rol_es_por_sucursal_gerente_en_el_origen_no_habilita_en_el_destino(): void
    {
        // Gerente en la sucursal de origen pero solo ventas en la de destino: no puede gestionar donde recibe.
        $usuario = $this->crearMiembro($this->destino, ClaveRol::Ventas);
        $this->crearMiembro($this->origen, ClaveRol::Gerente, usuario: $usuario);

        $this->pantalla($usuario)->assertDontSee('Copiar de otra sucursal')->call('copiar')->assertForbidden();
    }

    public function test_sin_otra_sucursal_con_catalogo_ver_no_hay_boton_ni_se_abre(): void
    {
        $sola = $this->crearTaller();
        $duena = $this->duenoDe($sola);

        $this->pantalla($duena, $sola)
            ->assertDontSee('Copiar de otra sucursal')
            ->call('abrirCopia')
            ->assertForbidden();

        // Con otra sucursal donde el rol no ve el catálogo, tampoco.
        $this->crearMiembro($this->origen, ClaveRol::Operario, usuario: $duena);

        $this->pantalla($duena, $sola)->assertDontSee('Copiar de otra sucursal')->call('abrirCopia')->assertForbidden();
    }

    public function test_solo_se_ofrecen_las_sucursales_de_la_persona(): void
    {
        $ajeno = $this->crearTaller(['nombre' => 'Taller de otra empresa']);
        $this->crearMiembro($ajeno, ClaveRol::Dueno); // otra persona
        $desactivada = $this->crearTaller(['nombre' => 'Visión Digital · Antigua']);
        $this->crearMiembro($desactivada, ClaveRol::Dueno, EstadoMembresia::Desactivado, usuario: $this->persona);
        $suspendida = $this->crearTaller(['nombre' => 'Visión Digital · Escuintla']);
        $this->crearMiembro($suspendida, ClaveRol::Dueno, usuario: $this->persona);
        $this->enPlataforma(fn () => $suspendida->forceFill(['estado' => 'suspendido'])->save());
        $this->crearMiembro($this->crearTaller(['nombre' => 'Visión Digital · Mixco']), ClaveRol::Gerente, usuario: $this->persona);

        $this->pantalla($this->persona)
            ->call('abrirCopia')
            ->assertSee('Visión Digital · Centro')
            ->assertSee('Visión Digital · Mixco')
            ->assertDontSee('Taller de otra empresa')
            ->assertDontSee('Visión Digital · Antigua')
            ->assertDontSee('Visión Digital · Escuintla')
            ->assertDontSee('Visión Digital · Zona 10</option>', false);
    }

    public function test_una_sucursal_ajena_no_se_puede_elegir_ni_leer_ni_copiar(): void
    {
        $ajeno = $this->crearTaller(['nombre' => 'Taller de otra empresa']);
        $this->crearServicio($this->crearCategoria($ajeno, 'Serigrafía'), 'Secreto del ajeno');
        $otraPersona = $this->duenoDe($ajeno);
        $this->crearMiembro($this->origen, ClaveRol::Ventas, usuario: $otraPersona);

        // Dos orígenes posibles, para que la ventana no preseleccione uno.
        $this->crearMiembro($this->crearTaller(['nombre' => 'Visión Digital · Mixco']), ClaveRol::Ventas, usuario: $this->persona);

        $this->pantalla($this->persona)
            ->call('abrirCopia')
            ->set('origen', $ajeno->uuid)
            ->assertSee('Esa sucursal no está entre las tuyas')
            ->assertDontSee('Secreto del ajeno')
            ->assertDontSee('Taller de otra empresa')
            ->call('copiar')
            ->assertHasErrors('copia')
            ->assertSet('copiando', true);

        $this->assertSame(0, $this->conteos($this->destino)['servicios']);
    }

    public function test_si_se_pierde_el_acceso_al_origen_con_la_ventana_abierta_copiar_se_rechaza(): void
    {
        $ventana = $this->pantalla($this->persona)->call('abrirCopia')->assertSet('origen', $this->origen->uuid);

        $this->enPlataforma(fn () => $this->origen->membresias()->where('usuario_id', $this->persona->id)->update(['estado' => EstadoMembresia::Desactivado]));
        $this->trabajarEn($this->destino, $this->persona);

        // La persona ya no tiene a dónde copiar: la ventana desaparece y la acción se rechaza sin copiar nada.
        $ventana->call('$refresh')->assertDontSee('Sucursal de origen')->assertDontSee('Copiar de otra sucursal')
            ->call('copiar')->assertHasErrors('copia');

        $this->assertSame(0, $this->conteos($this->destino)['servicios']);
    }

    public function test_un_taller_en_solo_lectura_por_mora_no_copia(): void
    {
        $pro = Plan::query()->create(['clave' => 'pro', 'nombre' => 'Crokis Pro', 'precio_mensual_centavos' => 34_900, 'precio_anual_centavos' => 349_000]);
        $this->enPlataforma(fn () => $this->destino->suscripcionVigente()->update([
            'plan_id' => $pro->id, 'ciclo' => 'mensual', 'estado' => 'pendiente', 'proximo_cobro_el' => now()->subDays(3)->toDateString(),
        ]));
        app(MoraDelTaller::class)->olvidar();

        // Dentro de la gracia todavía puede.
        $this->pantalla($this->persona)->assertSee('Copiar de otra sucursal')->call('abrirCopia')->assertOk();

        $this->enPlataforma(fn () => $this->destino->suscripcionVigente()->update(['proximo_cobro_el' => now()->subDays(10)->toDateString()]));
        app(MoraDelTaller::class)->olvidar();

        $this->pantalla($this->persona)
            ->assertSee('Tu catálogo está vacío')
            ->assertDontSee('Copiar de otra sucursal')
            ->call('abrirCopia')
            ->assertForbidden();

        $this->pantalla($this->persona)->call('copiar')->assertForbidden();
        $this->assertSame(0, $this->conteos($this->destino)['servicios']);
    }

    public function test_la_pagina_responde_para_quien_tiene_varias_sucursales(): void
    {
        $this->entrarComo($this->persona, $this->destino)
            ->get('/catalogo')
            ->assertOk();
    }
}
