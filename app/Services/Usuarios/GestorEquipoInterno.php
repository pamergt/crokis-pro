<?php

namespace App\Services\Usuarios;

use App\Enums\AmbitoRol;
use App\Enums\ClaveRol;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorDispositivos;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Acceso\GestorSesiones;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas del equipo interno de Crokis. Quien llama ya comprobó el permiso
 * `admin.internos.gestionar`. Reglas fijas:
 *
 *  - nadie cambia su propio rol ni se desactiva a sí mismo;
 *  - siempre queda al menos un Super-admin activo.
 */
final class GestorEquipoInterno
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly GestorSesiones $sesiones,
        private readonly GestorDispositivos $dispositivos,
        private readonly GestorInvitaciones $invitaciones,
    ) {}

    /**
     * @throws ValidationException
     */
    public function actualizarDatos(Usuario $usuario, string $nombre, string $correo, Usuario $actor): void
    {
        $this->exigirInterno($usuario);

        $usuario->fill(['nombre' => trim($nombre), 'correo' => $correo]);

        if (! $usuario->isDirty()) {
            return;
        }

        // El dominio se exige al cambiar el correo, no a quien ya lo tenía distinto.
        if ($usuario->isDirty('correo')) {
            GestorInvitaciones::exigirDominioInterno($usuario->correo);
        }

        $cambios = $usuario->getDirty();
        $usuario->save();

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_INTERNO,
            'interno.datos_actualizados',
            "Actualizó los datos de {$usuario->nombre}",
            sujeto: $usuario,
            datos: ['campos' => array_keys($cambios)],
            actor: $actor,
        );
    }

    /**
     * @throws ValidationException
     */
    public function cambiarRol(Usuario $usuario, Rol $rol, Usuario $actor): void
    {
        $this->exigirInterno($usuario);

        if ($rol->ambito !== AmbitoRol::Interno) {
            throw ValidationException::withMessages(['rol' => 'Ese rol no existe en el equipo interno.']);
        }

        if ($usuario->rol_interno_id === $rol->getKey()) {
            return;
        }

        if ($usuario->is($actor)) {
            throw ValidationException::withMessages(['rol' => 'No podés cambiar tu propio rol.']);
        }

        if ($this->esElUnicoSuperAdmin($usuario)) {
            throw ValidationException::withMessages(['rol' => 'Tiene que quedar al menos un Super-admin activo.']);
        }

        $anterior = $usuario->rolInterno;

        $usuario->forceFill(['rol_interno_id' => $rol->getKey()])->save();
        $usuario->setRelation('rolInterno', $rol);

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_INTERNO,
            'interno.rol_cambiado',
            "Cambió el rol de {$usuario->nombre}",
            "De {$anterior?->nombre} a {$rol->nombre}",
            sujeto: $usuario,
            datos: ['antes' => $anterior?->clave, 'despues' => $rol->clave],
            actor: $actor,
        );
    }

    /**
     * @throws ValidationException
     */
    public function desactivar(Usuario $usuario, Usuario $actor): void
    {
        $this->exigirInterno($usuario);

        if ($usuario->is($actor)) {
            throw ValidationException::withMessages(['estado' => 'No podés desactivarte a vos mismo.']);
        }

        if ($this->esElUnicoSuperAdmin($usuario)) {
            throw ValidationException::withMessages(['estado' => 'Tiene que quedar al menos un Super-admin activo.']);
        }

        DB::transaction(function () use ($usuario, $actor): void {
            $usuario->forceFill(['estado' => EstadoUsuario::Desactivado])->save();

            $this->sesiones->revocarTodas($usuario, GestorSesiones::MOTIVO_DESACTIVACION);
            $this->dispositivos->revocarTodos($usuario);
            $this->invitaciones->revocarPendientes($usuario);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_INTERNO,
                'interno.desactivado',
                "Desactivó a {$usuario->nombre}",
                sujeto: $usuario,
                actor: $actor,
            );
        });
    }

    /**
     * @throws ValidationException
     */
    public function reactivar(Usuario $usuario, Usuario $actor): void
    {
        $this->exigirInterno($usuario);

        if ($usuario->estado !== EstadoUsuario::Desactivado) {
            return;
        }

        $usuario->forceFill([
            'estado' => $usuario->password !== null ? EstadoUsuario::Activo : EstadoUsuario::Pendiente,
        ])->save();

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_INTERNO,
            'interno.reactivado',
            "Reactivó a {$usuario->nombre}",
            sujeto: $usuario,
            actor: $actor,
        );
    }

    public function esElUnicoSuperAdmin(Usuario $usuario): bool
    {
        if (! $usuario->estaActivo() || $usuario->rolInterno?->es(ClaveRol::SuperAdmin) !== true) {
            return false;
        }

        return Usuario::query()
            ->where('tipo', TipoUsuario::Interno)
            ->where('estado', EstadoUsuario::Activo)
            ->where('rol_interno_id', $usuario->rol_interno_id)
            ->whereKeyNot($usuario->getKey())
            ->doesntExist();
    }

    /**
     * @throws ValidationException
     */
    private function exigirInterno(Usuario $usuario): void
    {
        if (! $usuario->esInterno()) {
            throw ValidationException::withMessages(['usuario' => 'Esa cuenta no pertenece al equipo interno.']);
        }
    }
}
