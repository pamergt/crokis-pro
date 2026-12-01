<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\IngresarRequest;
use App\Services\Acceso\ResultadoIngreso;
use App\Services\Acceso\ServicioIngreso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class IngresoController extends Controller
{
    public function __construct(private readonly ServicioIngreso $ingreso) {}

    public function mostrar(Request $request): View
    {
        // Tras un bloqueo, la pantalla muestra la cuenta regresiva de ese correo.
        $bloqueo = $request->session()->get('acceso.bloqueo');
        $segundos = is_array($bloqueo) ? max(0, (int) $bloqueo['hasta'] - now()->getTimestamp()) : 0;

        return view('acceso.ingresar', [
            'segundosBloqueo' => $segundos,
            'correoBloqueado' => $segundos > 0 ? (string) $bloqueo['correo'] : '',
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
            // Vuelve a la página que pidió antes de iniciar sesión, si la había.
            ResultadoIngreso::COMPLETADO => redirect()->intended($this->ingreso->destino($resultado->usuario, $request)),
            ResultadoIngreso::REQUIERE_CODIGO => redirect()->route('acceso.verificar'),
            ResultadoIngreso::BLOQUEADO => redirect()->route('acceso.ingresar')->with('acceso.bloqueo', [
                'correo' => mb_strtolower($request->string('correo')->trim()->toString()),
                'hasta' => now()->getTimestamp() + $resultado->segundosDeEspera,
            ]),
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
