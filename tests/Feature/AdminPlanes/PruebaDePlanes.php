<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\CicloDeSuscripcion;
use App\Enums\ClaveRol;
use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Planes\OfertaDePlanes;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Base de las pruebas del módulo Planes del panel admin: los tres planes del
 * diseño, talleres con su suscripción y la pantalla de cada pestaña.
 */
abstract class PruebaDePlanes extends TestCase
{
    protected function gratis(): Plan
    {
        return $this->plan(Plan::CLAVE_GRATIS, [
            'nombre' => 'Gratis', 'descripcion' => 'Para probar el sistema.', 'limite_usuarios' => 2, 'limite_pedidos_mes' => 20,
            'limite_maquinas' => 3, 'incluye_reportes' => false, 'incluye_capacidad' => false, 'es_base' => true, 'orden' => 0,
        ]);
    }

    protected function pro(): Plan
    {
        return $this->plan('pro', [
            'nombre' => 'Crokis Pro · Taller', 'descripcion' => 'Todo el sistema sin límites.',
            'precio_mensual_centavos' => 34_900, 'precio_anual_centavos' => 349_000, 'incluye_soporte_prioritario' => true, 'orden' => 1,
        ]);
    }

    protected function multi(): Plan
    {
        return $this->plan('multi', [
            'nombre' => 'Crokis Pro · Multitaller', 'precio_mensual_centavos' => 59_900, 'precio_anual_centavos' => 599_000,
            'limite_talleres' => 5, 'visible' => false, 'orden' => 2,
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function plan(string $clave, array $atributos = []): Plan
    {
        return Plan::query()->firstOrCreate(['clave' => $clave], [
            'nombre' => $clave, 'precio_mensual_centavos' => 0, 'precio_anual_centavos' => 0, ...$atributos,
        ]);
    }

    /**
     * Un taller con su suscripción en curso (por defecto, Gratis sin cobro y al día).
     *
     * @param  array<string, mixed>  $suscripcion
     */
    protected function tallerCon(string $nombre, ?Plan $plan = null, EstadoSuscripcion $estado = EstadoSuscripcion::AlDia, array $suscripcion = []): Taller
    {
        $taller = Taller::factory()->create(['nombre' => $nombre]);
        $this->suscribir($taller, $plan ?? $this->gratis(), $estado, $suscripcion);

        return $taller;
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function suscribir(Taller $taller, Plan $plan, EstadoSuscripcion $estado = EstadoSuscripcion::AlDia, array $atributos = []): Suscripcion
    {
        $ciclo = $atributos['ciclo'] ?? ($plan->esGratis() ? CicloDeSuscripcion::SinCobro->value : CicloDeSuscripcion::Mensual->value);

        $cancelada = $atributos['cancelada_at'] ?? null;
        unset($atributos['cancelada_at']);

        $suscripcion = new Suscripcion([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => $ciclo,
            'estado' => $estado,
            'monto_centavos' => $ciclo === 'anual' ? $plan->precio_anual_centavos : ($ciclo === 'sin_cobro' ? 0 : $plan->precio_mensual_centavos),
            'inicia_el' => today()->subMonths(2),
            ...$atributos,
        ]);
        $suscripcion->forceFill(['cancelada_at' => $cancelada])->save();

        return $suscripcion;
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function cupon(string $codigo, array $atributos = [], ?Plan $plan = null): Cupon
    {
        $usos = $atributos['usos'] ?? 0;
        unset($atributos['usos']);

        $cupon = new Cupon([
            'codigo' => $codigo, 'tipo' => 'porcentaje', 'valor' => 50, 'limite_usos' => 20,
            'valido_desde' => today()->subMonth(), 'valido_hasta' => today()->addMonths(2), 'activo' => true, 'aplica_a_todos' => $plan === null,
            ...$atributos,
        ]);
        $cupon->forceFill(['usos' => $usos])->save();

        if ($plan !== null) {
            $cupon->planes()->attach($plan->getKey());
        }

        return $cupon;
    }

    protected function soloGratis(): void
    {
        app(OfertaDePlanes::class)->cambiar(OfertaDePlanes::SOLO_GRATIS, $this->crearInterno());
    }

    protected function darPermisosASoporte(string ...$claves): void
    {
        Rol::porClave(ClaveRol::Soporte)->sincronizarPermisos(
            Permiso::query()->whereIn('clave', $claves)->pluck('id')->all(),
        );
    }

    /**
     * Pantalla de una pestaña, vista por esa persona.
     *
     * @param  class-string  $componente
     */
    protected function pantalla(string $componente, ?Usuario $actor = null): Testable
    {
        $this->actingAs($actor ?? $this->crearInterno());
        $this->contexto()->usarPlataforma();

        return Livewire::withoutLazyLoading()->test($componente);
    }
}
