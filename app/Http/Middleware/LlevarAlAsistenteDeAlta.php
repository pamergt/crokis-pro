<?php

namespace App\Http\Middleware;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Configuracion\FeatureFlags;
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
    /** La función con la que el equipo de Crokis enciende o apaga el asistente guiado. */
    public const FUNCION = 'onboarding.guiado';

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly FeatureFlags $funciones,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Usuario|null $usuario */
        $usuario = $request->user();
        $taller = $this->contexto->taller();

        if ($usuario !== null
            && $taller !== null
            && AsistenteDeAlta::pendiente($taller)
            && $this->laGuiaEstaActiva($taller)
            && ! AsistenteDeAlta::estaPospuesto($taller)
            && $usuario->can('usuarios.gestionar')
            && $usuario->can('taller.editar')) {
            return redirect()->to(AsistenteDeAlta::urlDelPaso($taller));
        }

        return $next($request);
    }

    /**
     * El asistente guiado va activo salvo que el equipo lo apague (o lo limite a otros talleres) desde
     * Configuración → Funciones: sin esa función registrada, se comporta como activo.
     */
    private function laGuiaEstaActiva(Taller $taller): bool
    {
        return ! $this->funciones->existe(self::FUNCION) || $this->funciones->activa(self::FUNCION, $taller);
    }
}
