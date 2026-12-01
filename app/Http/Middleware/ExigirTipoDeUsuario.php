<?php

namespace App\Http\Middleware;

use App\Enums\TipoUsuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Separa los dos mundos: una persona de taller nunca ve el panel admin y
 * una del equipo interno nunca ve un workspace. Responde 404 para no
 * confirmar que la ruta existe.
 */
final class ExigirTipoDeUsuario
{
    public function handle(Request $request, Closure $next, string $tipo): Response
    {
        abort_unless($request->user()?->tipo === TipoUsuario::from($tipo), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
