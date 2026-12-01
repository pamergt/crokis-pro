<?php

namespace Tests\Feature\AdminSoporte;

use App\Enums\CanalDeTicket;
use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\OrigenDeMensaje;
use App\Enums\PrioridadDeTicket;
use App\Livewire\Admin\SoporteBandeja;
use App\Livewire\Admin\SoporteTicket;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use DateTimeInterface;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Base de las pruebas de Soporte del panel admin: tickets de varios talleres
 * y las pantallas montadas como lo haría el panel (ámbito de plataforma).
 */
abstract class PruebaDeSoporte extends TestCase
{
    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function ticket(Taller $taller, ?Usuario $autor = null, array $atributos = []): Ticket
    {
        $ticket = Ticket::query()->create([
            'taller_id' => $taller->getKey(),
            'autor_id' => ($autor ?? $this->duenoDe($taller))->getKey(),
            'asunto' => 'No me deja guardar',
            'estado' => EstadoDeTicket::Abierto,
            'prioridad' => PrioridadDeTicket::Media,
            'canal' => CanalDeTicket::Hilo,
            ...$atributos,
        ]);

        // El número lo asigna la base con una secuencia, y la fecha puede venir en los atributos.
        $ticket->refresh();

        return $ticket;
    }

    protected function mensaje(Ticket $ticket, OrigenDeMensaje $origen, string $texto, ?Usuario $autor = null, ?string $cuando = null): MensajeTicket
    {
        $mensaje = MensajeTicket::query()->create([
            'taller_id' => $ticket->taller_id,
            'ticket_id' => $ticket->getKey(),
            'origen' => $origen,
            'autor_id' => $autor?->getKey(),
            'texto' => $texto,
        ]);

        if ($cuando !== null) {
            $mensaje->forceFill(['created_at' => $cuando])->save();
        }

        return $mensaje;
    }

    /**
     * Hace que un ticket tenga la antigüedad pedida (created_at no se asigna en masa).
     */
    protected function antiguedad(Ticket $ticket, DateTimeInterface|string $cuando): Ticket
    {
        $ticket->forceFill(['created_at' => $cuando])->save();

        return $ticket;
    }

    protected function soloVer(): void
    {
        $this->darPermisosASoporte('admin.soporte.ver');
    }

    protected function darPermisosASoporte(string ...$claves): void
    {
        Rol::porClave(ClaveRol::Soporte)->sincronizarPermisos(
            Permiso::query()->whereIn('clave', $claves)->pluck('id')->all(),
        );
    }

    protected function bandeja(Usuario $usuario): Testable
    {
        $this->actingAs($usuario);

        return Livewire::withoutLazyLoading()->test(SoporteBandeja::class);
    }

    protected function detalle(Usuario $usuario, Ticket $ticket): Testable
    {
        $this->actingAs($usuario);

        return Livewire::test(SoporteTicket::class, ['ticket' => $ticket->uuid]);
    }
}
