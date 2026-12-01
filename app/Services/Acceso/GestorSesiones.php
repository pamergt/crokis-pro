<?php

namespace App\Services\Acceso;

use App\Models\Seguridad\DispositivoConfianza;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie as CookieHttp;

/**
 * Login tokenizado.
 *
 * Al iniciar sesión se genera un token aleatorio que viaja en una cookie
 * cifrada, HttpOnly y SameSite. En la base solo queda su SHA-256, con
 * vencimiento, dispositivo e IP. Cada petición autenticada se valida contra
 * esa fila, así una sesión se puede revocar al instante desde el servidor.
 */
final class GestorSesiones
{
    public const MOTIVO_SALIDA = 'salida';

    public const MOTIVO_CAMBIO_PASSWORD = 'cambio_password';

    public const MOTIVO_DESACTIVACION = 'desactivacion';

    public const MOTIVO_IMPERSONACION = 'impersonacion';

    public const MOTIVO_CAMBIO_CORREO = 'cambio_correo';

    private const LARGO_TOKEN = 64;

    private const ATRIBUTO_PETICION = 'crokis.token_sesion';

    /**
     * Emite un token para la persona y deja su cookie lista para la respuesta.
     */
    public function emitir(
        Usuario $usuario,
        Request $request,
        bool $recordar,
        ?DispositivoConfianza $dispositivo = null,
    ): TokenSesion {
        $plano = Str::random(self::LARGO_TOKEN);
        $ahora = now();

        $expira = $recordar
            ? $ahora->copy()->addDays((int) config('crokis.acceso.sesion.dias_recordada'))
            : $ahora->copy()->addHours((int) config('crokis.acceso.sesion.horas_maximas'));

        $token = TokenSesion::query()->create([
            'usuario_id' => $usuario->getKey(),
            'dispositivo_id' => $dispositivo?->getKey(),
            'token_hash' => self::hash($plano),
            'recordada' => $recordar,
            'ip' => $request->ip(),
            'agente_usuario' => Str::limit((string) $request->userAgent(), 500, ''),
            'ultimo_uso_at' => $ahora,
            'expira_at' => $expira,
        ]);

        // Sin «mantener sesión», la cookie muere al cerrar el navegador.
        $minutos = $recordar ? (int) $ahora->diffInMinutes($expira) : 0;

        Cookie::queue($this->cookie($plano, $minutos));
        $request->attributes->set(self::ATRIBUTO_PETICION, $token);

        return $token;
    }

    /**
     * Emite el token de una sesión de impersonación: el de `$objetivo`, con
     * vencimiento duro (no se renueva con el uso) y marcado con quién hay detrás.
     * La cookie muere al cerrar el navegador.
     */
    public function emitirImpersonacion(
        Usuario $objetivo,
        Usuario $impersonador,
        int $tallerId,
        string $motivo,
        Request $request,
        int $minutos,
    ): TokenSesion {
        $plano = Str::random(self::LARGO_TOKEN);
        $ahora = now();

        $token = new TokenSesion([
            'usuario_id' => $objetivo->getKey(),
            'token_hash' => self::hash($plano),
            'recordada' => false,
            'ip' => $request->ip(),
            'agente_usuario' => Str::limit((string) $request->userAgent(), 500, ''),
            'ultimo_uso_at' => $ahora,
            'expira_at' => $ahora->copy()->addMinutes($minutos),
        ]);
        $token->forceFill([
            'impersonador_id' => $impersonador->getKey(),
            'impersonacion_taller_id' => $tallerId,
            'impersonacion_motivo' => Str::limit($motivo, 200, ''),
        ])->save();

        Cookie::queue($this->cookie($plano, 0));
        $request->attributes->set(self::ATRIBUTO_PETICION, $token->setRelation('usuario', $objetivo)->setRelation('impersonador', $impersonador));

        return $token;
    }

    /**
     * Quien del equipo interno hay detrás de esta petición, si es una impersonación.
     */
    public function impersonadorDe(Request $request): ?Usuario
    {
        $token = $this->tokenDe($request);

        return $token?->esImpersonacion() ? $token->impersonador : null;
    }

    /**
     * Frena una acción que solo puede hacer la propia persona (cambiar su
     * contraseña o su correo, administrar al equipo) cuando alguien del
     * equipo interno está «dentro» de su taller.
     *
     * @throws ValidationException
     */
    public function exigirSesionPropia(Request $request): void
    {
        if ($this->impersonadorDe($request) !== null) {
            throw ValidationException::withMessages([
                'impersonacion' => 'No se puede hacer mientras estás dentro del taller como soporte de Crokis.',
            ]);
        }
    }

    /**
     * Persona autenticada de la petición, o nulo. Lo usa el guard `token-sesion`.
     */
    public function usuarioDe(Request $request): ?Usuario
    {
        return $this->tokenDe($request)?->usuario;
    }

    /**
     * Token vigente que acompaña a la petición.
     */
    public function tokenDe(Request $request): ?TokenSesion
    {
        if ($request->attributes->has(self::ATRIBUTO_PETICION)) {
            return $request->attributes->get(self::ATRIBUTO_PETICION);
        }

        $token = $this->resolver($request);
        $request->attributes->set(self::ATRIBUTO_PETICION, $token);

        return $token;
    }

    public function revocar(TokenSesion $token, string $motivo): void
    {
        if ($token->revocado_at !== null) {
            return;
        }

        $token->forceFill(['revocado_at' => now(), 'motivo_revocacion' => $motivo])->save();
    }

    /**
     * Cierra la sesión de esta petición y borra su cookie.
     */
    public function revocarActual(Request $request, string $motivo = self::MOTIVO_SALIDA): void
    {
        $token = $this->tokenDe($request);

        if ($token !== null) {
            $this->revocar($token, $motivo);
        }

        $request->attributes->set(self::ATRIBUTO_PETICION, null);
        Cookie::queue(Cookie::forget($this->nombreDeCookie()));
    }

    /**
     * Cierra todas las sesiones de la persona, salvo (opcionalmente) una.
     */
    public function revocarTodas(Usuario $usuario, string $motivo, ?TokenSesion $excepto = null): int
    {
        return TokenSesion::query()
            ->where('usuario_id', $usuario->getKey())
            ->whereNull('revocado_at')
            ->when($excepto !== null, fn ($consulta) => $consulta->whereKeyNot($excepto->getKey()))
            ->update(['revocado_at' => now(), 'motivo_revocacion' => $motivo]);
    }

    public static function hash(string $plano): string
    {
        return hash('sha256', $plano);
    }

    private function resolver(Request $request): ?TokenSesion
    {
        $plano = $request->cookie($this->nombreDeCookie());

        if (! is_string($plano) || strlen($plano) !== self::LARGO_TOKEN) {
            return null;
        }

        $token = TokenSesion::query()
            ->with(['usuario', 'impersonador'])
            ->where('token_hash', self::hash($plano))
            ->first();

        if ($token === null || ! $this->estaVigente($token) || ! $token->usuario?->estaActivo()) {
            return null;
        }

        // Una impersonación deja de valer en cuanto quien la inició deja de estar activo.
        if ($token->esImpersonacion() && ! $token->impersonador?->estaActivo()) {
            return null;
        }

        $this->registrarUso($token, $request);

        return $token;
    }

    private function estaVigente(TokenSesion $token): bool
    {
        if ($token->revocado_at !== null || $token->expira_at->isPast()) {
            return false;
        }

        // El vencimiento de una impersonación es duro: no depende de la inactividad.
        if ($token->esImpersonacion()) {
            return true;
        }

        if ($token->recordada) {
            return true;
        }

        $limite = now()->subMinutes((int) config('crokis.acceso.sesion.minutos_inactividad'));

        return $token->ultimo_uso_at->greaterThanOrEqualTo($limite);
    }

    /**
     * Anota el uso como mucho una vez por minuto, para no escribir en cada petición.
     */
    private function registrarUso(TokenSesion $token, Request $request): void
    {
        $intervalo = (int) config('crokis.acceso.sesion.segundos_entre_registros_de_uso');

        if ($token->ultimo_uso_at->greaterThan(now()->subSeconds($intervalo))) {
            return;
        }

        $token->forceFill(['ultimo_uso_at' => now(), 'ip' => $request->ip()])->save();
    }

    private function cookie(string $valor, int $minutos): CookieHttp
    {
        return Cookie::make(
            name: $this->nombreDeCookie(),
            value: $valor,
            minutes: $minutos,
            path: '/',
            domain: config('session.domain'),
            secure: config('session.secure'),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    private function nombreDeCookie(): string
    {
        return (string) config('crokis.acceso.sesion.cookie');
    }
}
