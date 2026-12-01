<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Services\Acceso\GestorSesiones;
use App\Services\Acceso\ServicioIngreso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «Elegí tu taller»: para quien tiene acceso a más de uno.
 */
final class SeleccionTallerController extends Controller
{
    public function __construct(
        private readonly ServicioIngreso $ingreso,
        private readonly GestorSesiones $sesiones,
    ) {}

    public function mostrar(Request $request): View|RedirectResponse
    {
        if ($this->sesiones->impersonadorDe($request) !== null) {
            return redirect()->route('taller.inicio');
        }

        $membresias = $request->user()
            ->membresiasVigentes()
            ->with(['taller', 'rol'])
            ->get()
            ->sortBy('taller.nombre')
            ->values();

        if ($membresias->count() === 1) {
            $this->ingreso->elegirTaller($membresias->first(), $request);

            return redirect()->route('taller.inicio');
        }

        return view('acceso.talleres', ['membresias' => $membresias]);
    }

    public function elegir(Request $request): RedirectResponse
    {
        if ($this->sesiones->impersonadorDe($request) !== null) {
            return redirect()->route('taller.inicio');
        }

        $datos = $request->validate(['taller' => ['required', 'uuid']]);

        // La membresía se busca entre las de la persona: nadie elige un taller ajeno.
        $membresia = $request->user()
            ->membresiasVigentes()
            ->whereHas('taller', fn ($consulta) => $consulta->where('uuid', $datos['taller']))
            ->firstOrFail();

        $this->ingreso->elegirTaller($membresia, $request);

        return redirect()->route('taller.inicio');
    }
}
