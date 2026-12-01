<?php

namespace Tests\Feature;

use App\Enums\ClaveRol;
use App\Models\Plataforma\Taller;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Páginas de «Estados y errores»: mismo diseño para los estados del taller
 * y para los errores HTTP, con textos en voseo.
 */
class ErroresTest extends TestCase
{
    public function test_una_direccion_que_no_existe_muestra_el_404_del_diseno(): void
    {
        $this->get('/esta-pagina-no-existe')
            ->assertNotFound()
            ->assertSee('Error 404')
            ->assertSee('No encontramos esta página')
            ->assertSee('El enlace puede estar roto o la página ya no existe.')
            ->assertSee('Ir al inicio')
            ->assertSee('¿Llegaste desde un enlace compartido?')
            ->assertSee('mailto:'.config('crokis.soporte.correo'));
    }

    public function test_una_persona_de_taller_que_pide_el_panel_admin_recibe_404(): void
    {
        $usuario = $this->duenoDe($this->crearTaller());

        foreach (['/admin', '/admin/usuarios-internos'] as $ruta) {
            $this->entrarComo($usuario)->get($ruta)
                ->assertNotFound()
                ->assertSee('No encontramos esta página')
                ->assertSee('href="'.url('/').'"', escape: false);
        }
    }

    public function test_el_equipo_interno_no_ve_un_workspace_y_su_inicio_es_el_panel(): void
    {
        $this->entrarComo($this->crearInterno())->get('/configuracion')
            ->assertNotFound()
            ->assertSee('No encontramos esta página')
            ->assertSee('href="'.route('admin.inicio').'"', escape: false);
    }

    /**
     * @return array<string, array{ClaveRol, string}>
     */
    public static function rolesSinConfiguracion(): array
    {
        return [
            'Ventas' => [ClaveRol::Ventas, 'Ventas'],
            'Operario' => [ClaveRol::Operario, 'Operario'],
        ];
    }

    #[DataProvider('rolesSinConfiguracion')]
    public function test_un_rol_sin_permiso_recibe_el_403_del_diseno(ClaveRol $rol, string $nombreDelRol): void
    {
        $taller = $this->crearTaller();
        $usuario = $this->crearMiembro($taller, $rol);

        $this->entrarComo($usuario, $taller)->get('/configuracion')
            ->assertForbidden()
            ->assertSee('Error 403')
            ->assertSee('No tenés permiso para ver esto')
            ->assertSee('Esta sección está restringida para tu rol.')
            ->assertSee("{$usuario->nombre} · {$nombreDelRol}")
            ->assertSee('Volver')
            ->assertSee('Pedile permiso a tu administrador');
    }

    public function test_quien_si_tiene_permiso_entra_y_un_visitante_va_al_ingreso(): void
    {
        $taller = $this->crearTaller();

        $this->get('/configuracion')->assertRedirect('/ingresar');

        foreach ([$this->duenoDe($taller), $this->crearMiembro($taller, ClaveRol::Gerente)] as $usuario) {
            $this->entrarComo($usuario, $taller)->get('/configuracion')->assertOk();
        }
    }

    public function test_un_soporte_sin_permiso_en_el_panel_recibe_403(): void
    {
        $this->entrarComo($this->crearInterno(ClaveRol::Soporte))->get('/admin/usuarios-internos')
            ->assertForbidden()
            ->assertSee('No tenés permiso para ver esto')
            ->assertSee('· Soporte');
    }

    public function test_un_taller_suspendido_ve_la_cuenta_pausada_y_puede_cerrar_sesion(): void
    {
        $taller = Taller::factory()->suspendido()->create(['nombre' => 'Serigrafía El Quetzal']);
        $usuario = $this->crearMiembro($taller, ClaveRol::Dueno, principal: true);
        $otro = $this->crearTaller(['nombre' => 'Taller Ajeno']);

        foreach (['/', '/configuracion', '/mi-cuenta'] as $ruta) {
            $this->entrarComo($usuario, $taller)->get($ruta)
                ->assertForbidden()
                ->assertSee('Cuenta pausada')
                ->assertSee('Tu cuenta está pausada')
                ->assertSee('Serigrafía El Quetzal')
                ->assertSee('Contactar soporte')
                ->assertSee('Tus órdenes y clientes siguen guardados.')
                ->assertSee('action="'.route('acceso.salir').'"', escape: false)
                ->assertSee('Cerrar sesión')
                ->assertDontSee('Taller Ajeno');
        }

        // El taller de al lado sigue entrando con normalidad.
        $this->entrarComo($this->duenoDe($otro), $otro)->get('/')->assertOk();
    }

    public function test_el_estado_de_pago_pendiente_lleva_al_plan_del_taller(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Serigrafía El Quetzal']);
        $this->trabajarEn($taller, $this->duenoDe($taller));

        $this->view('errores.estado', ['variante' => 'pago'])
            ->assertSee('Pago pendiente')
            ->assertSee('Tenés un pago pendiente')
            ->assertSee('Serigrafía El Quetzal')
            ->assertSee('Ver mi plan')
            ->assertSee(route('taller.configuracion', 'plan'))
            ->assertSee('Contactar soporte');
    }

    public function test_demasiados_pedidos_seguidos_muestran_el_429_del_diseno(): void
    {
        foreach (range(1, 6) as $intento) {
            $this->post('/recuperar', ['correo' => 'nadie@ejemplo.com'])->assertRedirect('/recuperar/enviado');
        }

        $this->post('/recuperar', ['correo' => 'nadie@ejemplo.com'])
            ->assertTooManyRequests()
            ->assertSee('Error 429')
            ->assertSee('Demasiados intentos')
            ->assertSee('Esperá un momento y volvé a intentar.');
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function otrosErrores(): array
    {
        return [
            'página vencida' => [419, 'La página venció', 'Volver a cargar'],
            'falla del servidor' => [500, 'Algo salió mal', 'Ir al inicio'],
            'mantenimiento' => [503, 'Estamos en mantenimiento', 'Volver a intentar'],
        ];
    }

    #[DataProvider('otrosErrores')]
    public function test_los_demas_errores_usan_el_mismo_diseno(int $codigo, string $titulo, string $accion): void
    {
        $this->view("errors.{$codigo}")
            ->assertSee("Error {$codigo}")
            ->assertSee($titulo)
            ->assertSee($accion)
            ->assertSee('Escribinos')
            ->assertSee('Términos')
            ->assertSee('Privacidad');
    }
}
