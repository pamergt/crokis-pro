<?php

namespace Tests\Feature\Maquinas;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Maquinas;
use App\Livewire\Taller\Maquinas\Capacidad;
use App\Livewire\Taller\Maquinas\Lista;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Quién entra a Máquinas y capacidad, quién puede cambiar algo y que un taller
 * nunca llega a las máquinas de otro.
 */
class MaquinasAccesoTest extends TestCase
{
    use CreaMaquinas;

    private Taller $taller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taller = $this->crearTaller();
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
    public function test_solo_dueno_y_gerente_entran_a_las_pantallas_de_maquinas(ClaveRol $rol, bool $entra): void
    {
        $this->maquina($this->taller);
        $usuario = $this->miembro($rol);

        foreach (['/maquinas', '/maquinas/capacidad', '/maquinas/equipo/nueva'] as $ruta) {
            $respuesta = $this->entrarComo($usuario, $this->taller)->get($ruta);

            $entra ? $respuesta->assertOk() : $respuesta->assertForbidden();
        }
    }

    public function test_la_pantalla_responde_con_el_skeleton_y_la_cabecera_con_las_cifras_del_taller(): void
    {
        $this->maquina($this->taller, 'serigrafia', ['cantidad' => 2]);
        $this->maquina($this->taller, 'bordado', ['nombre' => 'Bordadora', 'activa' => false]);

        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/maquinas')
            ->assertOk()
            ->assertSee('2 máquinas · 3 unidades · 1 de 6 técnicas activas')
            ->assertSee('Cargando tus máquinas…')
            ->assertDontSee('Todavía no registrás máquinas');
    }

    public function test_sin_maquinas_dibuja_el_estado_vacio_sin_skeleton(): void
    {
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)
            ->get('/maquinas')
            ->assertOk()
            ->assertSee('Todavía no registrás máquinas')
            ->assertSee('Agregá tu primera máquina')
            ->assertSee('Equipo del taller y su carga')
            ->assertDontSee('Cargando tus máquinas…');
    }

    public function test_quien_solo_puede_ver_no_ve_los_botones_que_cambian_algo_y_recibe_403_en_el_editor(): void
    {
        Rol::porClave(ClaveRol::Operario)->sincronizarPermisos(Permiso::query()->whereIn('clave', ['maquinas.ver'])->pluck('id')->all());
        $maquina = $this->maquina($this->taller);
        $lector = $this->miembro(ClaveRol::Operario);

        $this->entrarComo($lector, $this->taller)->get('/maquinas')->assertOk()->assertDontSee('Agregar máquina');
        $this->entrarComo($lector, $this->taller)->get('/maquinas/equipo/nueva')->assertForbidden();
        $this->entrarComo($lector, $this->taller)->get("/maquinas/equipo/{$maquina->uuid}")->assertForbidden();

        $this->trabajarEn($this->taller, $lector);

        Livewire::withoutLazyLoading()->test(Lista::class)
            ->assertSee('Pulpo automático')
            ->assertSee('Disponible para programar')
            ->assertDontSee('Editar')
            ->assertDontSeeHtml('role="switch"')
            ->call('alternar', $maquina->uuid)
            ->assertForbidden();

        // Una respuesta 403 cierra el ámbito del taller, como al terminar una petición.
        $this->trabajarEn($this->taller, $lector);

        Livewire::withoutLazyLoading()->test(Capacidad::class)
            ->assertSee('declaradas / semana')
            ->assertDontSeeHtml('aria-label="Subir capacidad declarada"')
            ->call('ajustar', 'serigrafia', 1)
            ->assertForbidden();
    }

    public function test_quien_no_puede_ver_recibe_403_tambien_en_el_componente(): void
    {
        $this->trabajarEn($this->taller, $this->miembro(ClaveRol::Ventas));

        Livewire::withoutLazyLoading()->test(Maquinas::class)->assertForbidden();
        Livewire::withoutLazyLoading()->test(Lista::class)->assertForbidden();
        Livewire::withoutLazyLoading()->test(Capacidad::class)->assertForbidden();
    }

    public function test_una_vista_desconocida_es_404(): void
    {
        $this->entrarComo($this->duenoDe($this->taller), $this->taller)->get('/maquinas/otra')->assertNotFound();
    }

    public function test_el_editor_busca_por_uuid_dentro_del_taller(): void
    {
        $propia = $this->maquina($this->taller);
        $ajena = $this->maquina($this->crearTaller());
        $dueno = $this->duenoDe($this->taller);

        $this->entrarComo($dueno, $this->taller)->get("/maquinas/equipo/{$propia->uuid}")->assertOk()->assertSee('Pulpo automático');
        $this->entrarComo($dueno, $this->taller)->get("/maquinas/equipo/{$ajena->uuid}")->assertNotFound();
        $this->entrarComo($dueno, $this->taller)->get('/maquinas/equipo/'.Str::uuid())->assertNotFound();
        $this->entrarComo($dueno, $this->taller)->get("/maquinas/equipo/{$propia->id}")->assertNotFound();
        $this->entrarComo($dueno, $this->taller)->get('/maquinas/equipo/no-es-uuid')->assertNotFound();
    }

    public function test_la_lista_y_la_capacidad_solo_muestran_lo_del_propio_taller(): void
    {
        $this->maquina($this->taller, 'serigrafia', ['nombre' => 'Pulpo propio']);
        $ajeno = $this->crearTaller();
        $this->maquina($ajeno, 'bordado', ['nombre' => 'Bordadora ajena']);

        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::withoutLazyLoading()->test(Lista::class)->assertSee('Pulpo propio')->assertDontSee('Bordadora ajena');
        Livewire::withoutLazyLoading()->test(Capacidad::class)->assertSee('Pulpo propio')->assertDontSee('Bordadora ajena');
    }

    public function test_una_maquina_de_otro_taller_no_se_puede_tocar_con_su_uuid(): void
    {
        $ajena = $this->maquina($this->crearTaller());

        $this->trabajarEn($this->taller, $this->duenoDe($this->taller));

        Livewire::withoutLazyLoading()->test(Lista::class)->call('alternar', $ajena->uuid)->assertNotFound();

        $this->contexto()->usarPlataforma();
        $this->assertTrue($ajena->fresh()->activa);
    }

    private function miembro(ClaveRol $rol): Usuario
    {
        return $rol === ClaveRol::Dueno ? $this->duenoDe($this->taller) : $this->crearMiembro($this->taller, $rol);
    }
}
