<?php

namespace Database\Factories\Seguridad;

use App\Enums\ClaveRol;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Usuario>
 */
class UsuarioFactory extends Factory
{
    public const PASSWORD = 'Crokis2026';

    protected $model = Usuario::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->name(),
            'correo' => fake()->unique()->safeEmail(),
            'password' => self::PASSWORD,
            'tipo' => TipoUsuario::Taller,
            'estado' => EstadoUsuario::Activo,
            'activado_at' => now(),
        ];
    }

    public function configure(): static
    {
        // Tipo, estado y rol no son asignables en masa: la fábrica los fuerza.
        return $this->afterMaking(function (Usuario $usuario): void {
            $usuario->forceFill($usuario->getAttributes());
        });
    }

    public function newModel(array $attributes = []): Usuario
    {
        return (new Usuario)->forceFill($attributes);
    }

    public function interno(ClaveRol $rol = ClaveRol::SuperAdmin): static
    {
        return $this->state(fn (): array => [
            'tipo' => TipoUsuario::Interno,
            'rol_interno_id' => Rol::porClave($rol)->getKey(),
        ]);
    }

    public function pendiente(): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoUsuario::Pendiente,
            'password' => null,
            'activado_at' => null,
        ]);
    }

    public function desactivado(): static
    {
        return $this->state(fn (): array => ['estado' => EstadoUsuario::Desactivado]);
    }
}
