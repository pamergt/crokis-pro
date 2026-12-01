<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\IngresarRequest;
use App\Services\Acceso\ResultadoIngreso;
use App\Services\Acceso\ServicioIngreso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

final class IngresoController extends Controller
{
    public function __construct(private readonly ServicioIngreso $ingreso) {}

    public function mostrar(Request $request): View
    {
        // Si el correo que se intentó sigue bloqueado, la pantalla muestra la cuenta regresiva.
        $correo = (string) $request->session()->get('acceso.correo_bloqueado', '');
        $clave = ServicioIngreso::claveDeBloqueo($correo);
        $bloqueado = $correo !== '' && RateLimiter::tooManyAttempts($clave, (int) config('crokis.acceso.intentos_maximos'));

        return view('acceso.ingresar', [
            'segundosBloqueo' => $bloqueado ? RateLimiter::availableIn($clave) : 0,
            'correoBloqueado' => $bloqueado ? $correo : '',
        ]);
    }

    public function ingresar(IngresarRequest $request): RedirectResponse
    {
        $resultado = $this->ingreso->intentar(
            $request->string('correo')->toString(),
            $request->string('password')->toString(),
            $request->boolean('recordar'),
            $request,
        );

        return match ($resultado->estado) {
            ResultadoIngreso::COMPLETADO => redirect()->to($this->ingreso->destino($resultado->usuario, $request)),
            ResultadoIngreso::REQUIERE_CODIGO => redirect()->route('acceso.verificar'),
            ResultadoIngreso::BLOQUEADO => redirect()->route('acceso.ingresar')
                ->with('acceso.correo_bloqueado', mb_strtolower($request->string('correo')->trim()->toString())),
            default => redirect()->route('acceso.ingresar')
                ->withInput($request->only('correo', 'recordar'))
                ->withErrors(['credenciales' => 'Correo o contraseña incorrectos']),
        };
    }

    public function salir(Request $request): RedirectResponse
    {
        $this->ingreso->salir($request);

        return redirect()->route('acceso.ingresar');
    }
}
