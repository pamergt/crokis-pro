<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Services\Acceso\GestorCodigos;
use App\Services\Acceso\ResultadoIngreso;
use App\Services\Acceso\ServicioIngreso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Segundo paso del ingreso: código de 6 dígitos enviado al correo.
 */
final class VerificacionController extends Controller
{
    public function __construct(
        private readonly ServicioIngreso $ingreso,
        private readonly GestorCodigos $codigos,
    ) {}

    public function mostrar(Request $request): View|RedirectResponse
    {
        $usuario = $this->ingreso->usuarioPendiente($request);

        if ($usuario === null) {
            return redirect()->route('acceso.ingresar');
        }

        $codigo = $this->codigos->vigente($usuario);

        return view('acceso.verificar', [
            'correo' => $usuario->correo,
            'segundosVigencia' => $codigo === null ? 0 : max(0, (int) now()->diffInSeconds($codigo->expira_at, false)),
            'segundosReenvio' => $this->codigos->segundosParaReenviar($usuario),
        ]);
    }

    public function verificar(Request $request): RedirectResponse
    {
        $datos = $request->validate(
            ['codigo' => ['required', 'string', 'digits:'.config('crokis.acceso.codigo.digitos')]],
            ['codigo.*' => 'Escribí los 6 dígitos del código.'],
        );

        $resultado = $this->ingreso->verificarCodigo($datos['codigo'], $request);

        return match ($resultado->estado) {
            ResultadoIngreso::COMPLETADO => redirect()->intended($this->ingreso->destino($resultado->usuario, $request)),
            ResultadoIngreso::CODIGO_INVALIDO => redirect()->route('acceso.verificar')
                ->withErrors(['codigo' => 'Ese código no es correcto. Revisalo e intentá de nuevo.']),
            default => redirect()->route('acceso.ingresar')
                ->withErrors(['credenciales' => 'El código venció. Iniciá sesión de nuevo.']),
        };
    }

    public function reenviar(Request $request): RedirectResponse
    {
        if ($this->ingreso->usuarioPendiente($request) === null) {
            return redirect()->route('acceso.ingresar');
        }

        $this->ingreso->reenviarCodigo($request);

        return redirect()->route('acceso.verificar')->with('estado', 'Te enviamos un código nuevo.');
    }
}
