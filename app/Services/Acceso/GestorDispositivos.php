<?php

namespace App\Services\Acceso;

use App\Models\Seguridad\DispositivoConfianza;
use App\Models\Seguridad\TokenSesion;
use App\Models\Seguridad\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Dispositivos de confianza: navegadores que ya pasaron la verificación en
 * dos pasos y no vuelven a pedir código mientras dure la confianza.
 */
final class GestorDispositivos
{
    private const LARGO_TOKEN = 64;

    /**
     * Devuelve el dispositivo si este navegador sigue siendo de confianza para la persona.
     */
    public function confiable(Usuario $usuario, Request $request): ?DispositivoConfianza
    {
        $plano = $request->cookie($this->nombreDeCookie());

        if (! is_string($plano) || strlen($plano) !== self::LARGO_TOKEN) {
            return null;
        }

        $dispositivo = DispositivoConfianza::query()
            ->where('token_hash', GestorSesiones::hash($plano))
            ->where('usuario_id', $usuario->getKey())
            ->whereNull('revocado_at')
            ->where('expira_at', '>', now())
            ->first();

        $dispositivo?->forceFill(['ultimo_uso_at' => now(), 'ip' => $request->ip()])->save();

        return $dispositivo;
    }

    /**
     * Marca este navegador como de confianza y deja su cookie lista.
     */
    public function confiar(Usuario $usuario, Request $request): DispositivoConfianza
    {
        $plano = Str::random(self::LARGO_TOKEN);
        $dias = (int) config($usuario->esInterno() ? 'crokis.acceso.dispositivo.dias_confianza_interno' : 'crokis.acceso.dispositivo.dias_confianza');

        $dispositivo = DispositivoConfianza::query()->create([
            'usuario_id' => $usuario->getKey(),
            'token_hash' => GestorSesiones::hash($plano),
            'nombre' => self::describir($request->userAgent()),
            'ip' => $request->ip(),
            'agente_usuario' => Str::limit((string) $request->userAgent(), 500, ''),
            'ultimo_uso_at' => now(),
            'expira_at' => now()->addDays($dias),
        ]);

        Cookie::queue(Cookie::make(
            name: $this->nombreDeCookie(),
            value: $plano,
            minutes: $dias * 24 * 60,
            path: '/',
            domain: config('session.domain'),
            secure: config('session.secure'),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        ));

        return $dispositivo;
    }

    /**
     * Retira la confianza de los dispositivos de la persona, salvo (opcionalmente) uno.
     */
    public function revocarTodos(Usuario $usuario, ?int $exceptoId = null): int
    {
        return DispositivoConfianza::query()
            ->where('usuario_id', $usuario->getKey())
            ->whereNull('revocado_at')
            ->when($exceptoId !== null, fn ($consulta) => $consulta->whereKeyNot($exceptoId))
            ->update(['revocado_at' => now()]);
    }

    public function revocar(DispositivoConfianza $dispositivo): void
    {
        $dispositivo->forceFill(['revocado_at' => now()])->save();

        TokenSesion::query()
            ->where('dispositivo_id', $dispositivo->getKey())
            ->whereNull('revocado_at')
            ->update(['revocado_at' => now(), 'motivo_revocacion' => 'dispositivo_revocado']);
    }

    /**
     * «Chrome en macOS» a partir del agente de usuario.
     */
    public static function describir(?string $agente): string
    {
        $agente = (string) $agente;

        $navegador = match (true) {
            str_contains($agente, 'Edg/') => 'Edge',
            str_contains($agente, 'OPR/') => 'Opera',
            str_contains($agente, 'Firefox/') => 'Firefox',
            str_contains($agente, 'Chrome/') => 'Chrome',
            str_contains($agente, 'Safari/') => 'Safari',
            default => 'Navegador',
        };

        $sistema = match (true) {
            str_contains($agente, 'iPhone'), str_contains($agente, 'iPad') => 'iOS',
            str_contains($agente, 'Android') => 'Android',
            str_contains($agente, 'Windows') => 'Windows',
            str_contains($agente, 'Mac OS X') => 'macOS',
            str_contains($agente, 'Linux') => 'Linux',
            default => 'dispositivo desconocido',
        };

        return "{$navegador} en {$sistema}";
    }

    private function nombreDeCookie(): string
    {
        return (string) config('crokis.acceso.dispositivo.cookie');
    }
}
