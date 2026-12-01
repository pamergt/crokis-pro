<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Enums\ClaveRol;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Logistica\Envio;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\Transportista;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use Database\Seeders\CatalogosSeeder;
use Illuminate\Support\Collection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Base de las pruebas de Configuración del panel admin: los datos de
 * referencia de la plataforma (planes, transportistas, flags, plantillas de
 * correo y ajustes), un Super-admin y ayudas para probar cada sección.
 */
abstract class PruebaDeConfiguracionAdmin extends TestCase
{
    protected Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogosSeeder::class);

        $this->admin = $this->crearInterno();
    }

    /**
     * Un componente de Configuración, visto por `$actor` (el Super-admin, si no se dice).
     *
     * @param  class-string  $componente
     */
    protected function pantalla(string $componente, ?Usuario $actor = null): Testable
    {
        $this->actingAs($actor ?? $this->admin);
        $this->contexto()->usarPlataforma();

        return Livewire::withoutLazyLoading()->test($componente);
    }

    /**
     * El rol Soporte pasa a tener solo estos permisos.
     */
    protected function darPermisosASoporte(string ...$claves): void
    {
        Rol::porClave(ClaveRol::Soporte)->sincronizarPermisos(
            Permiso::query()->whereIn('clave', $claves)->pluck('id')->all(),
        );
    }

    /**
     * Entradas de la bitácora de un evento, de la más vieja a la más nueva.
     *
     * @return Collection<int, RegistroAuditoria>
     */
    protected function bitacora(string $evento): Collection
    {
        return RegistroAuditoria::query()->where('evento', $evento)->orderBy('id')->get();
    }

    /**
     * Un envío del taller con ese transportista (para contar en cuántos talleres se usa).
     */
    protected function envio(Taller $taller, string $transportista): Envio
    {
        $cliente = Cliente::query()->create(['taller_id' => $taller->getKey(), 'nombre' => 'Cervecería Zona 4', 'telefono' => '5550 1002', 'forma_pago' => 'anticipo_50']);

        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => 1000 + Pedido::query()->count() + 1,
            'cliente_id' => $cliente->getKey(),
            'forma_entrega' => 'domicilio',
            'fecha_entrega' => now()->addDays(2)->toDateString(),
            'total_centavos' => 600_000,
        ]);
        $pedido->forceFill(['estado' => 'listo_para_entregar'])->save();

        return Envio::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'modo' => 'nacional',
            'transportista_id' => Transportista::query()->where('clave', $transportista)->value('id'),
        ]);
    }
}
