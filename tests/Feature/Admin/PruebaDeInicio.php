<?php

namespace Tests\Feature\Admin;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Livewire\Admin\Inicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\Ticket;
use App\Services\Acceso\GestorSesiones;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lo común de las pruebas del dashboard del panel admin: talleres, dueños,
 * tickets e invitaciones con fechas a la medida, y la pantalla ya cargada.
 * Fecha fija: miércoles 9 de septiembre de 2026, 3:00 PM (hora de Guatemala).
 */
abstract class PruebaDeInicio extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-09 15:00:00');
    }

    protected function ahora(): CarbonImmutable
    {
        return CarbonImmutable::now();
    }

    /**
     * Un taller sin dueño ni plan, con las fechas que se pidan («2026-08-25 10:00» o «-3 days»).
     * No terminó el asistente de alta, salvo que se diga: así no suma novedades de «activó su cuenta».
     *
     * @param  array<string, mixed>  $atributos
     */
    protected function taller(string $nombre, array $atributos = []): Taller
    {
        foreach (['created_at', 'ultima_actividad_at'] as $fecha) {
            if (isset($atributos[$fecha])) {
                $atributos[$fecha] = CarbonImmutable::parse($atributos[$fecha]);
            }
        }

        return Taller::factory()->create(['nombre' => $nombre, 'onboarding_completado_at' => null, ...$atributos]);
    }

    protected function pendiente(string $nombre, array $atributos = []): Taller
    {
        return $this->taller($nombre, ['estado' => EstadoTaller::Pendiente, ...$atributos]);
    }

    /**
     * Quien será el dueño de un taller pendiente: su cuenta y su membresía todavía sin aceptar.
     */
    protected function duenoPendiente(Taller $taller): Usuario
    {
        return $this->crearMiembro($taller, ClaveRol::Dueno, EstadoMembresia::Pendiente, principal: true);
    }

    protected function invitar(Taller $taller, Usuario $dueno, string $envio): Invitacion
    {
        return Invitacion::query()->create([
            'token_hash' => GestorSesiones::hash('token-de-prueba-'.$taller->getKey().'-'.$envio),
            'usuario_id' => $dueno->getKey(),
            'taller_id' => $taller->getKey(),
            'rol_id' => Rol::porClave(ClaveRol::Dueno)->getKey(),
            'envios' => 1,
            'ultimo_envio_at' => CarbonImmutable::parse($envio),
            'expira_at' => CarbonImmutable::parse($envio)->addDays(7),
        ]);
    }

    /**
     * Un ticket de un taller. `$creado` y los demás tiempos son fechas o «-3 hours».
     *
     * @param  array<string, mixed>  $atributos
     */
    protected function ticket(Taller $taller, EstadoDeTicket $estado = EstadoDeTicket::Abierto, string $creado = '-2 hours', array $atributos = []): Ticket
    {
        foreach (['primera_respuesta_at', 'resuelto_at'] as $fecha) {
            if (isset($atributos[$fecha])) {
                $atributos[$fecha] = CarbonImmutable::parse($atributos[$fecha]);
            }
        }

        $ticket = new Ticket(['taller_id' => $taller->getKey(), 'asunto' => 'No me deja agregar la bordadora', 'estado' => $estado]);

        $ticket->forceFill([
            'created_at' => CarbonImmutable::parse($creado),
            'updated_at' => CarbonImmutable::parse($creado),
            ...$atributos,
        ])->save();

        return $ticket;
    }

    /**
     * Los permisos del rol Soporte (por defecto solo ve el panel, los talleres y el soporte).
     */
    protected function darPermisosASoporte(string ...$claves): void
    {
        Rol::porClave(ClaveRol::Soporte)->sincronizarPermisos(
            Permiso::query()->whereIn('clave', $claves)->pluck('id')->all(),
        );
    }

    /**
     * El dashboard ya cargado (sin la carga diferida), visto por esa persona.
     */
    protected function pantalla(Usuario $actor): Testable
    {
        $this->actingAs($actor);
        $this->contexto()->usarPlataforma();

        return Livewire::withoutLazyLoading()->test(Inicio::class);
    }
}
