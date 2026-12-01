<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\EstadoMembresia;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reenviar el enlace de activación al dueño de un taller que todavía no
 * activó su cuenta. Quien llama ya comprobó `admin.talleres.gestionar`.
 */
final class ActivacionDelDueno
{
    public function __construct(
        private readonly GestorInvitaciones $invitaciones,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * @throws ValidationException si el dueño ya activó su cuenta o el último enlace es muy reciente
     */
    public function reenviar(Taller $taller, Usuario $actor): void
    {
        $dueno = Membresia::query()
            ->with('usuario')
            ->where('taller_id', $taller->getKey())
            ->where('es_principal', true)
            ->where('estado', EstadoMembresia::Pendiente)
            ->first()?->usuario;

        if ($dueno === null) {
            throw ValidationException::withMessages(['invitacion' => 'El dueño ya activó su cuenta: no hay enlace que reenviar.']);
        }

        DB::transaction(function () use ($taller, $dueno, $actor): void {
            $this->invitaciones->reenviar($dueno, $taller, $actor);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'taller.enlace_reenviado',
                "Reenvió el enlace de activación a {$dueno->correo}",
                sujeto: $taller,
                actor: $actor,
                tallerId: $taller->getKey(),
            );
        });
    }
}
