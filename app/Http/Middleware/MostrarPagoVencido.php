<?php

namespace App\Http\Middleware;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Plataforma\Planes\MoraDelTaller;
use App\Support\Tenencia\ContextoTaller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Al entrar al Inicio con el taller en solo lectura por un pago vencido, el
 * Dueño (quien puede gestionar la facturación) ve primero la pantalla «Tenés un
 * pago pendiente». «Seguir consultando» la deja pasar durante esa sesión: es el
 * mismo patrón que el asistente de alta (`LlevarAlAsistenteDeAlta`). Quien no
 * puede regularizar el pago no se desvía nunca.
 *
 * Se engancha al Inicio en `AppServiceProvider` (la ruta `taller.inicio`).
 */
final class MostrarPagoVencido
{
    private const SESION_POSPUESTO = 'pago_vencido.pospuesto';

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly MoraDelTaller $moras,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Usuario|null $usuario */
        $usuario = $request->user();
        $taller = $this->contexto->taller();

        if ($usuario !== null
            && $taller !== null
            && $usuario->can('facturacion.gestionar')
            && ! self::estaPospuesto($taller)
            && $this->moras->de($taller)?->soloLectura === true) {
            return response()->view('errores.estado', [
                'variante' => 'pago',
                'posponer' => route('taller.pago_vencido.posponer'),
            ]);
        }

        return $next($request);
    }

    /**
     * «Seguir consultando»: esta sesión puede entrar al Inicio sin ver el aviso.
     */
    public static function posponer(Taller $taller): void
    {
        session()->put(self::SESION_POSPUESTO, $taller->getKey());
    }

    public static function estaPospuesto(Taller $taller): bool
    {
        return session(self::SESION_POSPUESTO) === $taller->getKey();
    }
}
