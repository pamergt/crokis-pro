<?php

namespace App\Http\Middleware;

use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\ServicioIngreso;
use App\Support\Tenencia\ContextoTaller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fija el taller con el que trabaja la persona durante la petición.
 *
 * El taller sale de la sesión, pero no se confía en ella: en cada petición
 * se vuelve a comprobar que la membresía sigue activa. A partir de acá,
 * Eloquent y PostgreSQL solo dejan ver filas de ese taller.
 */
final class EstablecerTallerActual
{
    private const MINUTOS_ENTRE_REGISTROS_DE_ACTIVIDAD = 10;

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly ServicioIngreso $ingreso,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $membresia = $this->membresiaElegida($usuario, $request);

        if ($membresia === null) {
            $vigentes = $usuario->membresiasVigentes()->with(['taller', 'rol'])->get();

            if ($vigentes->isEmpty()) {
                $this->ingreso->salir($request);

                return redirect()->route('acceso.ingresar');
            }

            if ($vigentes->count() > 1) {
                return redirect()->route('acceso.talleres');
            }

            $membresia = $vigentes->first();
            $this->ingreso->elegirTaller($membresia, $request);
        }

        $taller = $membresia->taller;

        return $this->contexto->comoTaller($taller, function () use ($taller, $request, $next): Response {
            if ($taller->estaSuspendido()) {
                return response()->view('errores.estado', ['variante' => 'suspendida'], Response::HTTP_FORBIDDEN);
            }

            $limite = now()->subMinutes(self::MINUTOS_ENTRE_REGISTROS_DE_ACTIVIDAD);

            if ($taller->ultima_actividad_at === null || $taller->ultima_actividad_at->lessThan($limite)) {
                $taller->forceFill(['ultima_actividad_at' => now()])->saveQuietly();
            }

            return $next($request);
        }, $membresia);
    }

    private function membresiaElegida(Usuario $usuario, Request $request): ?Membresia
    {
        $tallerId = $request->session()->get(ServicioIngreso::SESION_TALLER);

        if (! is_int($tallerId)) {
            return null;
        }

        $membresia = $usuario->membresiasVigentes()
            ->with(['taller', 'rol'])
            ->where('taller_id', $tallerId)
            ->first();

        if ($membresia === null) {
            $request->session()->forget(ServicioIngreso::SESION_TALLER);
        }

        return $membresia;
    }
}
