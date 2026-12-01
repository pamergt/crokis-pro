<?php

namespace Database\Factories\Plataforma;

use App\Enums\EstadoTaller;
use App\Models\Plataforma\Taller;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Taller>
 */
class TallerFactory extends Factory
{
    protected $model = Taller::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Taller '.fake()->unique()->company(),
            'departamento' => 'Guatemala',
            'municipio_zona' => 'Zona '.fake()->numberBetween(1, 21),
            'telefono' => fake()->numerify('#### ####'),
            'estado' => EstadoTaller::Activo,
            // Un taller de prueba ya terminó el asistente de alta; para uno recién creado, `sinAlta()`.
            'onboarding_completado_at' => now(),
        ];
    }

    public function newModel(array $attributes = []): Taller
    {
        return (new Taller)->forceFill($attributes);
    }

    public function suspendido(): static
    {
        return $this->state(fn (): array => [
            'estado' => EstadoTaller::Suspendido,
            'estado_previo' => EstadoTaller::Activo,
            'suspendido_at' => now(),
        ]);
    }

    public function sinAlta(): static
    {
        return $this->state(fn (): array => ['onboarding_completado_at' => null]);
    }

    public function pendiente(): static
    {
        return $this->state(fn (): array => ['estado' => EstadoTaller::Pendiente]);
    }
}
