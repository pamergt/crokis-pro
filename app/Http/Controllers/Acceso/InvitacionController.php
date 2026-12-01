<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Rules\PasswordSegura;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Acceso\ServicioIngreso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «Activar cuenta»: la persona invitada define su nombre y su contraseña.
 */
final class InvitacionController extends Controller
{
    public function __construct(
        private readonly GestorInvitaciones $invitaciones,
        private readonly ServicioIngreso $ingreso,
    ) {}

    public function mostrar(Request $request, string $token): View
    {
        // Si había otra sesión abierta en este navegador, se cierra antes de activar.
        if ($request->user() !== null) {
            $this->ingreso->salir($request);
        }

        $invitacion = $this->invitaciones->buscarVigente($token);

        if ($invitacion === null) {
            return view('acceso.activar', ['variante' => 'invalido']);
        }

        return view('acceso.activar', [
            // «admin»: dueño de un taller nuevo o equipo interno. «empleado»: lo invitó alguien del taller.
            'variante' => $invitacion->taller !== null && $invitacion->invitadoPor?->esDeTaller() ? 'empleado' : 'admin',
            'invitacion' => $invitacion,
            'token' => $token,
        ]);
    }

    public function aceptar(Request $request, string $token): View|RedirectResponse
    {
        $invitacion = $this->invitaciones->buscarVigente($token);

        if ($invitacion === null) {
            return view('acceso.activar', ['variante' => 'invalido']);
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:120'],
            'password' => ['required', 'string', new PasswordSegura, 'confirmed'],
            'terminos' => ['accepted'],
        ], [
            'nombre.*' => 'Escribí tu nombre completo.',
            'password.required' => 'Escribí una contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'terminos.accepted' => 'Tenés que aceptar los términos para activar la cuenta.',
        ]);

        $usuario = $this->invitaciones->aceptar($invitacion, $datos['nombre'], $datos['password']);

        $this->ingreso->ingresarTrasActivar($usuario, $request);

        // «¡Cuenta activada! Te llevamos a tu taller»: la vista redirige sola.
        return view('acceso.activar', [
            'variante' => 'exito',
            'destino' => $this->ingreso->destino($usuario, $request),
        ]);
    }
}
