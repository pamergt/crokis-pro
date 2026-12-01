<?php

namespace App\Services\Usuarios;

use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorDispositivos;
use App\Services\Acceso\GestorSesiones;
use App\Services\Auditoria\Bitacora;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Lo que una persona hace sobre su propia cuenta.
 */
final class GestorCuenta
{
    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly GestorSesiones $sesiones,
        private readonly GestorDispositivos $dispositivos,
    ) {}

    /**
     * Cambia la contraseña pidiendo la actual. Cierra las demás sesiones y
     * retira la confianza de los otros dispositivos.
     *
     * @throws ValidationException
     */
    public function cambiarPassword(Usuario $usuario, string $actual, string $nueva, Request $request): void
    {
        if (! Hash::check($actual, (string) $usuario->password)) {
            throw ValidationException::withMessages(['actual' => 'La contraseña actual no coincide.']);
        }

        if (Hash::check($nueva, (string) $usuario->password)) {
            throw ValidationException::withMessages(['nueva' => 'La contraseña nueva tiene que ser distinta de la actual.']);
        }

        DB::transaction(function () use ($usuario, $nueva, $request): void {
            $usuario->forceFill(['password' => $nueva, 'password_cambiada_at' => now()])->save();

            $actual = $this->sesiones->tokenDe($request);

            $this->sesiones->revocarTodas($usuario, GestorSesiones::MOTIVO_CAMBIO_PASSWORD, excepto: $actual);
            $this->dispositivos->revocarTodos($usuario, exceptoId: $actual?->dispositivo_id);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_ACCESO,
                'acceso.password_cambiada',
                "{$usuario->nombre} cambió su contraseña",
                sujeto: $usuario,
                actor: $usuario,
            );
        });
    }

    /**
     * Define una contraseña nueva desde el enlace de recuperación. No queda
     * ninguna sesión ni dispositivo de confianza: quien entre de nuevo pasa
     * otra vez por el código.
     */
    public function restablecerPassword(Usuario $usuario, string $nueva): void
    {
        DB::transaction(function () use ($usuario, $nueva): void {
            $usuario->forceFill(['password' => $nueva, 'password_cambiada_at' => now()])->save();

            $this->sesiones->revocarTodas($usuario, GestorSesiones::MOTIVO_CAMBIO_PASSWORD);
            $this->dispositivos->revocarTodos($usuario);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_ACCESO,
                'acceso.password_restablecida',
                "{$usuario->nombre} restableció su contraseña",
                sujeto: $usuario,
                actor: $usuario,
            );
        });
    }
}
