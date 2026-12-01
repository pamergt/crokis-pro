<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad de toda respuesta web, incluida una Content
 * Security Policy con nonce: un script inyectado no se ejecuta.
 */
final class CabecerasDeSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->politica());
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function politica(): string
    {
        $nonce = Vite::cspNonce();
        $vite = app()->isLocal() && Vite::isRunningHot() ? ' '.$this->origenDeVite() : '';
        $ws = $vite !== '' ? ' '.str_replace('http', 'ws', trim($vite)) : '';

        return implode('; ', [
            "default-src 'self'",
            // 'unsafe-eval' lo necesita Alpine (que trae Livewire) para evaluar sus expresiones.
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'{$vite}",
            "style-src 'self' 'unsafe-inline'{$vite}",
            "img-src 'self' data: blob:",
            "font-src 'self' data:{$vite}",
            "connect-src 'self'{$vite}{$ws}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    private function origenDeVite(): string
    {
        $url = parse_url(trim((string) file_get_contents(public_path('hot'))));

        return ($url['scheme'] ?? 'http').'://'.($url['host'] ?? 'localhost').(isset($url['port']) ? ':'.$url['port'] : '');
    }
}
