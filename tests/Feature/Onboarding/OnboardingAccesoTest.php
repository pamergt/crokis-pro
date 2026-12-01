<?php

namespace Tests\Feature\Onboarding;

use App\Enums\ClaveRol;
use App\Livewire\Taller\Onboarding\Maquinas;
use App\Models\Catalogo\Tecnica;
use App\Models\Produccion\Maquina;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Quién entra al asistente de alta, a qué paso puede entrar y que un taller
 * nunca llega a lo de otro.
 */
class OnboardingAccesoTest extends TestCase
{
    use PreparaAsistente;

    /**
     * @return array<string, array{ClaveRol, bool}>
     */
    public static function roles(): array
    {
        return [
            'Dueño' => [ClaveRol::Dueno, true],
            'Gerente' => [ClaveRol::Gerente, false],
            'Ventas' => [ClaveRol::Ventas, false],
            'Operario' => [ClaveRol::Operario, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_solo_el_dueno_entra_al_asistente(ClaveRol $rol, bool $entra): void
    {
        $taller = $this->tallerNuevo();
        $usuario = $rol === ClaveRol::Dueno ? $this->duenoDe($taller) : $this->crearMiembro($taller, $rol);

        $respuesta = $this->entrarComo($usuario, $taller)->get('/bienvenida');

        $entra ? $respuesta->assertOk()->assertSee('Empezar') : $respuesta->assertForbidden();
    }

    public function test_quien_no_inicio_sesion_va_al_ingreso(): void
    {
        $this->get('/bienvenida')->assertRedirect(route('acceso.ingresar'));
    }

    public function test_un_paso_que_no_existe_da_404(): void
    {
        $taller = $this->tallerNuevo();

        $this->entrarComo($this->duenoDe($taller), $taller)->get('/bienvenida/inexistente')->assertNotFound();
    }

    public function test_el_dueno_de_un_taller_con_el_alta_terminada_tambien_puede_volver_a_los_pasos(): void
    {
        $taller = $this->tallerHastaCapacidad();
        app(AsistenteDeAlta::class)->terminar($taller, $this->duenoDe($taller));

        foreach (['datos', 'maquinas', 'verificacion', 'listo'] as $paso) {
            $this->entrarComo($this->duenoDe($taller), $taller)->get("/bienvenida/{$paso}")->assertOk();
        }
    }

    public function test_no_se_salta_a_un_paso_si_faltan_los_obligatorios_anteriores(): void
    {
        $taller = $this->conDatos($this->tallerNuevo());
        $duenio = $this->duenoDe($taller);

        // Con los datos hechos puede entrar a «Técnicas», no a lo que sigue.
        $this->entrarComo($duenio, $taller)->get('/bienvenida/tecnicas')->assertOk();

        foreach (['capacidad', 'maquinas', 'equipo', 'verificacion'] as $paso) {
            $this->entrarComo($duenio, $taller)->get("/bienvenida/{$paso}")->assertRedirect(route('taller.onboarding', 'tecnicas'));
        }
    }

    public function test_sin_datos_el_unico_paso_posible_es_el_primero(): void
    {
        $taller = $this->tallerNuevo();

        $this->entrarComo($this->duenoDe($taller), $taller)->get('/bienvenida/capacidad')
            ->assertRedirect(route('taller.onboarding', 'datos'));
    }

    public function test_el_cierre_solo_existe_cuando_el_alta_termino(): void
    {
        $taller = $this->tallerHastaCapacidad();

        $this->entrarComo($this->duenoDe($taller), $taller)->get('/bienvenida/listo')
            ->assertRedirect(route('taller.onboarding', 'maquinas'));
    }

    public function test_el_asistente_trabaja_siempre_con_el_taller_de_la_sesion(): void
    {
        $taller = $this->tallerNuevo(['nombre' => 'Taller de Ana']);
        $otro = $this->tallerNuevo(['nombre' => 'Taller de Beto']);

        $this->entrarComo($this->duenoDe($taller), $taller)->get('/bienvenida')
            ->assertSee('Taller de Ana')
            ->assertDontSee('Taller de Beto');
    }

    public function test_una_maquina_de_otro_taller_no_se_ve_ni_se_edita_ni_se_elimina(): void
    {
        $taller = $this->tallerHastaCapacidad();
        $otro = $this->tallerNuevo(['nombre' => 'Taller de Beto']);
        $ajena = Maquina::query()->create([
            'taller_id' => $otro->getKey(),
            'tecnica_id' => Tecnica::query()->where('clave', 'serigrafia')->value('id'),
            'nombre' => 'Pulpo de Beto',
            'tipo' => 'Pulpo manual',
            'cantidad' => 1,
            'piezas_por_hora' => 60,
            'horas_por_semana' => 40,
        ])->refresh();

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(Maquinas::class)
            ->assertDontSee('Pulpo de Beto')
            ->call('editar', $ajena->uuid)
            ->assertNotFound();

        Livewire::test(Maquinas::class)
            ->call('eliminar', $ajena->uuid)
            ->assertNotFound();

        $this->contexto()->usarPlataforma();
        $this->assertNull($ajena->refresh()->deleted_at);
    }

    public function test_un_gerente_no_puede_usar_los_pasos_aunque_llegue_al_componente(): void
    {
        $taller = $this->tallerHastaCapacidad();
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);

        $this->trabajarEn($taller, $gerente);

        Livewire::test(Maquinas::class)->assertForbidden();
    }
}
