<?php

namespace App\Http\Middleware;

use App\Support\Tenencia\ContextoTaller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel admin: el equipo de Crokis cruza talleres. Va siempre después de
 * `auth` y `tipo:interno`.
 */
final class UsarAmbitoDePlataforma
{
    public function __construct(private readonly ContextoTaller $contexto) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->contexto->comoPlataforma(fn (): Response => $next($request));
    }
}
