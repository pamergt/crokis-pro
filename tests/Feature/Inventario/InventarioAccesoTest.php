<?php

namespace Tests\Feature\Inventario;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Inventario;
use App\Livewire\Taller\InventarioMovimiento;
use App\Livewire\Taller\InventarioNuevo;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Quién entra a Inventario, quién puede cambiar algo y que un taller nunca
 * llega a los insumos de otro.
 */
class InventarioAccesoTest extends TestCase
{
    use CreaInventario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararTaller();
    }

    /**
     * @return array<string, array{ClaveRol, bool}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno, true],
            'Gerente' => [ClaveRol::Gerente, true],
            'Ventas' => [ClaveRol::Ventas, false],
            'Operario' => [ClaveRol::Operario, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_solo_dueno_y_gerente_entran_a_las_pantallas_de_inventario(ClaveRol $rol, bool $entra): void
    {
        $insumo = $this->insumo();
        $usuario = $this->miembro($rol);

        foreach (['/inventario', '/inventario/nuevo', "/inventario/{$insumo->uuid}/movimiento"] as $ruta) {
            $respuesta = $this->entrarComo($usuario, $this->taller)->get($ruta);

            $entra ? $respuesta->assertOk() : $respuesta->assertForbidden();
        }
    }

    public function test_el_menu_lleva_a_inventario_a_quien_lo_puede_ver(): void
    {
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/')
            ->assertOk()
            ->assertSee('href="'.route('taller.inventario').'"', false);
    }

    public function test_la_pantalla_responde_con_el_skeleton_y_la_cabecera_con_las_cifras_del_taller(): void
    {
        $this->insumo(nombre: 'Tinta blanca plastisol', existencia: 3, reorden: 20, atributos: ['costo_unitario_centavos' => 38_500]);
        $this->insumo(nombre: 'Playera blanca M', existencia: 240, reorden: 100, atributos: ['costo_unitario_centavos' => 2_250]);

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/inventario')
            ->assertOk()
            ->assertSee('2 insumos · Q 6,555.00 en materiales')
            ->assertSee('Cargando tu inventario…')
            ->assertDontSee('Todavía no llevás inventario');
    }

    public function test_sin_insumos_la_cabecera_es_la_generica(): void
    {
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/inventario')
            ->assertOk()
            ->assertSee('Materiales del taller')
            ->assertSee('Cargando tu inventario…');
    }

    public function test_un_solo_insumo_se_cuenta_en_singular(): void
    {
        $this->insumo();

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/inventario')
            ->assertSee('1 insumo · Q 3,850.00 en materiales');
    }

    public function test_quien_solo_puede_ver_no_ve_los_botones_que_cambian_algo_y_recibe_403_en_los_formularios(): void
    {
        Rol::porClave(ClaveRol::Operario)->sincronizarPermisos(Permiso::query()->whereIn('clave', ['inventario.ver'])->pluck('id')->all());
        $insumo = $this->insumo(existencia: 2, reorden: 5);
        $lector = $this->miembro(ClaveRol::Operario);

        $this->entrarComo($lector, $this->taller)->get('/inventario')->assertOk();
        $this->entrarComo($lector, $this->taller)->get('/inventario/nuevo')->assertForbidden();
        $this->entrarComo($lector, $this->taller)->get("/inventario/{$insumo->uuid}/movimiento")->assertForbidden();

        $this->trabajarEn($this->taller, $lector);

        Livewire::withoutLazyLoading()->test(Inventario::class)
            ->assertSee('Tinta blanca plastisol')
            ->assertSee('1 insumo por debajo del punto de reorden')
            ->assertDontSee('Agregar insumo')
            ->assertDontSee('Registrar entrada')
            ->assertDontSee('Movimiento');
    }

    public function test_quien_no_puede_ver_recibe_403_tambien_en_los_componentes(): void
    {
        $insumo = $this->insumo();
        $ventas = $this->miembro(ClaveRol::Ventas);

        $this->trabajarEn($this->taller, $ventas);
        Livewire::withoutLazyLoading()->test(Inventario::class)->assertForbidden();

        $this->trabajarEn($this->taller, $ventas);
        Livewire::test(InventarioNuevo::class)->assertForbidden();

        $this->trabajarEn($this->taller, $ventas);
        Livewire::test(InventarioMovimiento::class, ['insumo' => $insumo->uuid])->assertForbidden();
    }

    public function test_un_taller_no_llega_a_los_insumos_de_otro(): void
    {
        $otro = $this->crearTaller();
        $ajeno = $this->insumo($otro, 'Tinta ajena');
        $propio = $this->insumo(nombre: 'Tinta propia');
        $gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);

        $this->entrarComo($gerente, $this->taller)->get("/inventario/{$ajeno->uuid}/movimiento")->assertNotFound();
        $this->entrarComo($gerente, $this->taller)->get("/inventario/{$propio->uuid}/movimiento")->assertOk();

        $this->trabajarEn($this->taller, $gerente);

        Livewire::withoutLazyLoading()->test(Inventario::class)
            ->assertSee('Tinta propia')
            ->assertDontSee('Tinta ajena');
    }

    public function test_un_uuid_que_no_lo_es_no_llega_a_la_base(): void
    {
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/inventario/no-es-un-uuid/movimiento')
            ->assertNotFound();
    }
}
