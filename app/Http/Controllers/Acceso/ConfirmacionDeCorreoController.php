<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Services\Usuarios\GestorCuenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Completa un cambio de correo desde el enlace enviado al buzón nuevo.
 */
final class ConfirmacionDeCorreoController extends Controller
{
    public function __invoke(Request $request, string $token, GestorCuenta $cuenta): RedirectResponse
    {
        $usuario = $cuenta->confirmarCambioDeCorreo($token);

        // Con sesión abierta vuelve a su cuenta; sin sesión, al ingreso.
        $destino = match (true) {
            $request->user() === null => route('acceso.ingresar'),
            $request->user()->esInterno() => route('admin.inicio'),
            default => route('taller.cuenta'),
        };

        if ($usuario === null) {
            return redirect()->to($destino)->withErrors([
                'credenciales' => 'Ese enlace para confirmar el correo ya no es válido. Pedí el cambio de nuevo desde Mi cuenta.',
            ]);
        }

        return redirect()->to($destino)->with('estado', "Listo: desde ahora entrás con {$usuario->correo}.");
    }
}
