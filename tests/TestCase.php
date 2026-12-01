<?php

namespace Tests;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\ServicioIngreso;
use App\Support\Tenencia\ContextoTaller;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Roles y permisos son parte del sistema: toda prueba arranca con ellos. */
    protected bool $seed = true;

    protected string $seeder = RolesYPermisosSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas de backend no dependen de haber compilado el frontend.
        $this->withoutVite();

        // Las pruebas preparan datos de cualquier taller; cada petición HTTP
        // fija su propio ámbito y, al terminar, vuelve a este.
        $this->contexto()->usarPlataforma();
    }

    protected function contexto(): ContextoTaller
    {
        return $this->app->make(ContextoTaller::class);
    }

    /**
     * Taller activo con su dueño principal y plan Gratis sin límites de prueba.
     *
     * @param  array<string, mixed>  $atributos
     */
    protected function crearTaller(array $atributos = [], ?Plan $plan = null): Taller
    {
        $taller = Taller::factory()->create($atributos);

        $this->crearMiembro($taller, ClaveRol::Dueno, principal: true);

        $plan ??= Plan::query()->firstOrCreate(
            ['clave' => 'prueba'],
            ['nombre' => 'Plan de prueba', 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0],
        );

        Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => 'sin_cobro',
            'estado' => 'al_dia',
            'inicia_el' => now(),
        ]);

        return $taller;
    }

    /**
     * Persona activa con un rol en el taller.
     */
    protected function crearMiembro(
        Taller $taller,
        ClaveRol $rol = ClaveRol::Operario,
        EstadoMembresia $estado = EstadoMembresia::Activo,
        bool $principal = false,
        ?Usuario $usuario = null,
    ): Usuario {
        // refresh(): el modelo queda con todas sus columnas, como llega en una petición real.
        $usuario ??= Usuario::factory()->create()->refresh();

        Membresia::query()->create([
            'usuario_id' => $usuario->getKey(),
            'taller_id' => $taller->getKey(),
            'rol_id' => Rol::porClave($rol)->getKey(),
            'estado' => $estado,
            'es_principal' => $principal,
            'aceptada_at' => $estado === EstadoMembresia::Pendiente ? null : now(),
        ]);

        return $usuario;
    }

    protected function duenoDe(Taller $taller): Usuario
    {
        return $taller->membresias()->where('es_principal', true)->firstOrFail()->usuario;
    }

    protected function crearInterno(ClaveRol $rol = ClaveRol::SuperAdmin): Usuario
    {
        return Usuario::factory()->interno($rol)->create()->refresh();
    }

    /**
     * Autentica a la persona y, si es de taller, la deja trabajando en ese taller.
     */
    protected function entrarComo(Usuario $usuario, ?Taller $taller = null): static
    {
        $this->actingAs($usuario);

        if ($usuario->esDeTaller()) {
            $taller ??= $usuario->membresiasVigentes()->firstOrFail()->taller;
            $this->withSession([ServicioIngreso::SESION_TALLER => $taller->getKey()]);
        }

        return $this;
    }

    /**
     * Para probar un componente Livewire de taller sin pasar por HTTP:
     * fija el ámbito como lo haría el middleware `taller.actual`.
     */
    protected function trabajarEn(Taller $taller, Usuario $usuario): static
    {
        $membresia = $taller->membresias()->with('rol')->where('usuario_id', $usuario->getKey())->firstOrFail();

        $this->actingAs($usuario);
        $this->contexto()->usarTaller($taller, $membresia);

        return $this;
    }
}
