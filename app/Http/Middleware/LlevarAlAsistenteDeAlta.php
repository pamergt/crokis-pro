<?php

namespace App\Http\Middleware;

use App\Models\Seguridad\Usuario;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use App\Support\Tenencia\ContextoTaller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Al entrar al Inicio, lleva al dueño de un taller recién activado al paso del
 * asistente de alta en el que se quedó. «Terminar después» lo deja trabajar
 * durante esa sesión; quien no puede completar el alta (no es dueño) no se
 * desvía nunca.
 */
final class LlevarAlAsistenteDeAlta
{
    public function __construct(private readonly ContextoTaller $contexto) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Usuario|null $usuario */
        $usuario = $request->user();
        $taller = $this->contexto->taller();

        if ($usuario !== null
            && $taller !== null
            && AsistenteDeAlta::pendiente($taller)
            && ! AsistenteDeAlta::estaPospuesto($taller)
            && $usuario->can('usuarios.gestionar')
            && $usuario->can('taller.editar')) {
            return redirect()->to(AsistenteDeAlta::urlDelPaso($taller));
        }

        return $next($request);
    }
}
