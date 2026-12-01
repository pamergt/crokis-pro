<?php

namespace App\Services\Usuarios;

use App\Models\Seguridad\CambioCorreo;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\ConfirmarCorreoNuevo;
use App\Notifications\Acceso\CorreoDeAccesoCambiado;
use App\Services\Acceso\GestorDispositivos;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Acceso\GestorSesiones;
use App\Services\Auditoria\Bitacora;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lo que una persona hace sobre su propia cuenta.
 */
final class GestorCuenta
{
    private const CAMBIOS_DE_CORREO_POR_HORA = 3;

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
        $this->sesiones->exigirSesionPropia($request);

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

    /**
     * Pide cambiar el correo de acceso. El correo no cambia todavía: se
     * manda un enlace al buzón nuevo y el cambio se hace al confirmarlo.
     *
     * @throws ValidationException
     */
    public function solicitarCambioDeCorreo(Usuario $usuario, string $correoNuevo): CambioCorreo
    {
        $this->sesiones->exigirSesionPropia(request());

        $correoNuevo = mb_strtolower(trim($correoNuevo));
        $limite = 'cuenta:cambio-correo:'.$usuario->getKey();

        if (RateLimiter::tooManyAttempts($limite, self::CAMBIOS_DE_CORREO_POR_HORA)) {
            throw ValidationException::withMessages(['correo' => 'Pediste varios cambios seguidos. Probá de nuevo en un rato.']);
        }

        if ($this->correoEnUso($correoNuevo, $usuario)) {
            throw ValidationException::withMessages(['correo' => 'Ese correo ya lo usa otra cuenta.']);
        }

        if ($usuario->esInterno()) {
            GestorInvitaciones::exigirDominioInterno($correoNuevo);
        }

        RateLimiter::hit($limite, 3600);

        $token = Str::random(64);
        $minutos = (int) config('crokis.acceso.cambio_correo.minutos_vigencia');

        $cambio = DB::transaction(function () use ($usuario, $correoNuevo, $token, $minutos): CambioCorreo {
            // Un pedido nuevo deja sin efecto los anteriores.
            CambioCorreo::query()->where('usuario_id', $usuario->getKey())->whereNull('confirmado_at')->delete();

            $cambio = CambioCorreo::query()->create([
                'usuario_id' => $usuario->getKey(),
                'correo_nuevo' => $correoNuevo,
                'token_hash' => GestorSesiones::hash($token),
                'expira_at' => now()->addMinutes($minutos),
            ]);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_ACCESO,
                'acceso.cambio_de_correo_pedido',
                "{$usuario->nombre} pidió cambiar su correo de acceso",
                "A {$correoNuevo}",
                sujeto: $usuario,
                actor: $usuario,
            );

            return $cambio;
        });

        Notification::route('mail', $correoNuevo)->notify(new ConfirmarCorreoNuevo($usuario->primerNombre(), $token, $minutos));

        return $cambio;
    }

    /**
     * Correo nuevo que la persona todavía no confirmó, si hay uno vigente.
     */
    public function correoPorConfirmar(Usuario $usuario): ?string
    {
        return CambioCorreo::query()
            ->where('usuario_id', $usuario->getKey())
            ->whereNull('confirmado_at')
            ->where('expira_at', '>', now())
            ->latest('id')
            ->value('correo_nuevo');
    }

    /**
     * Completa el cambio desde el enlace que llegó al buzón nuevo.
     *
     * @return Usuario|null la cuenta ya con su correo nuevo, o nulo si el enlace no sirve
     */
    public function confirmarCambioDeCorreo(string $token): ?Usuario
    {
        if (strlen($token) !== 64) {
            return null;
        }

        return DB::transaction(function () use ($token): ?Usuario {
            $cambio = CambioCorreo::query()
                ->with('usuario')
                ->where('token_hash', GestorSesiones::hash($token))
                ->whereNull('confirmado_at')
                ->where('expira_at', '>', now())
                ->lockForUpdate()
                ->first();

            $usuario = $cambio?->usuario;

            if ($usuario === null || ! $usuario->estaActivo() || $this->correoEnUso($cambio->correo_nuevo, $usuario)) {
                return null;
            }

            $anterior = $usuario->correo;

            // Los enlaces de recuperación que hayan salido al correo viejo dejan de servir.
            Password::broker()->deleteToken($usuario);

            $usuario->forceFill(['correo' => $cambio->correo_nuevo])->save();
            $cambio->forceFill(['confirmado_at' => now()])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_ACCESO,
                'acceso.correo_cambiado',
                "{$usuario->nombre} cambió su correo de acceso",
                "De {$anterior} a {$usuario->correo}",
                sujeto: $usuario,
                datos: ['antes' => $anterior, 'despues' => $usuario->correo],
                actor: $usuario,
            );

            Notification::route('mail', $anterior)->notify(new CorreoDeAccesoCambiado($usuario->primerNombre(), $usuario->correo));

            return $usuario;
        });
    }

    private function correoEnUso(string $correo, Usuario $salvo): bool
    {
        return Usuario::withTrashed()->where('correo', $correo)->whereKeyNot($salvo->getKey())->exists();
    }
}
