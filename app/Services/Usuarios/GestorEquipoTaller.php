<?php

namespace App\Services\Usuarios;

use App\Enums\AmbitoRol;
use App\Enums\EstadoMembresia;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Acceso\GestorSesiones;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas del equipo de un taller. Quien llama ya comprobó el permiso
 * `usuarios.gestionar`; acá viven las reglas que no dependen del rol:
 *
 *  - nadie cambia su propio rol ni se desactiva a sí mismo;
 *  - el dueño principal no cambia de rol ni se desactiva.
 */
final class GestorEquipoTaller
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly GestorSesiones $sesiones,
        private readonly GestorInvitaciones $invitaciones,
    ) {}

    /**
     * @throws ValidationException
     */
    public function cambiarRol(Membresia $membresia, Rol $rol, Usuario $actor): void
    {
        $this->exigirQueSePuedaTocar($membresia, $actor, 'rol');

        if ($rol->ambito !== AmbitoRol::Taller) {
            throw ValidationException::withMessages(['rol' => 'Ese rol no existe en los talleres.']);
        }

        if ($membresia->rol_id === $rol->getKey()) {
            return;
        }

        $anterior = $membresia->rol;

        $membresia->forceFill(['rol_id' => $rol->getKey()])->save();
        $membresia->setRelation('rol', $rol);

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_USUARIO,
            'usuario.rol_cambiado',
            "Cambió el rol de {$membresia->usuario->nombre}",
            "De {$anterior->nombre} a {$rol->nombre}",
            sujeto: $membresia->usuario,
            datos: ['antes' => $anterior->clave, 'despues' => $rol->clave],
            actor: $actor,
            tallerId: $membresia->taller_id,
        );
    }

    /**
     * @throws ValidationException
     */
    public function desactivar(Membresia $membresia, Usuario $actor): void
    {
        $this->exigirQueSePuedaTocar($membresia, $actor, 'estado');

        DB::transaction(function () use ($membresia, $actor): void {
            $membresia->forceFill([
                'estado' => EstadoMembresia::Desactivado,
                'desactivada_at' => now(),
            ])->save();

            $usuario = $membresia->usuario;

            // Un enlace de invitación que siga dando vueltas deja de servir.
            $this->invitaciones->revocarPendientes($usuario, $membresia->taller);

            // Si ya no le queda ningún taller, sus sesiones dejan de servir en el acto.
            if (! $usuario->membresiasVigentes()->exists()) {
                $this->sesiones->revocarTodas($usuario, GestorSesiones::MOTIVO_DESACTIVACION);
            }

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_USUARIO,
                'usuario.desactivado',
                "Desactivó a {$usuario->nombre}",
                sujeto: $usuario,
                actor: $actor,
                tallerId: $membresia->taller_id,
            );
        });
    }

    /**
     * @throws ValidationException
     */
    public function reactivar(Membresia $membresia, Usuario $actor): void
    {
        $this->exigirMismoTaller($membresia, $actor);

        if ($membresia->estado !== EstadoMembresia::Desactivado) {
            return;
        }

        if ($membresia->taller->cupoDeUsuariosAgotado()) {
            throw ValidationException::withMessages([
                'estado' => "Tu plan permite hasta {$membresia->taller->limiteDeUsuarios()} usuarios. Mejorá tu plan para reactivar a esta persona.",
            ]);
        }

        $usuario = $membresia->usuario;

        // Quien nunca activó su cuenta vuelve a «pendiente»: todavía le falta crear su contraseña.
        $membresia->forceFill([
            'estado' => $usuario->estaActivo() ? EstadoMembresia::Activo : EstadoMembresia::Pendiente,
            'desactivada_at' => null,
        ])->save();

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_USUARIO,
            'usuario.reactivado',
            "Reactivó a {$usuario->nombre}",
            sujeto: $usuario,
            actor: $actor,
            tallerId: $membresia->taller_id,
        );
    }

    /**
     * @throws ValidationException
     */
    private function exigirQueSePuedaTocar(Membresia $membresia, Usuario $actor, string $campo): void
    {
        $this->exigirMismoTaller($membresia, $actor);

        if ($membresia->usuario_id === $actor->getKey()) {
            throw ValidationException::withMessages([
                $campo => $campo === 'rol'
                    ? 'No podés cambiar tu propio rol.'
                    : 'No podés desactivarte a vos mismo.',
            ]);
        }

        if ($membresia->es_principal) {
            throw ValidationException::withMessages([
                $campo => 'El dueño principal del taller no se puede modificar.',
            ]);
        }
    }

    /**
     * Defensa en profundidad: quien actúa tiene que ser miembro activo del
     * mismo taller, aunque la pantalla ya busque la membresía dentro del suyo.
     *
     * @throws ValidationException
     */
    private function exigirMismoTaller(Membresia $membresia, Usuario $actor): void
    {
        $this->sesiones->exigirSesionPropia(request());

        $esDelTaller = Membresia::query()
            ->where('taller_id', $membresia->taller_id)
            ->where('usuario_id', $actor->getKey())
            ->activas()
            ->exists();

        if (! $esDelTaller) {
            throw ValidationException::withMessages(['usuario' => 'Esa persona no pertenece a tu taller.']);
        }
    }
}
