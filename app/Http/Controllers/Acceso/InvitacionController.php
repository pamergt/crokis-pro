<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Models\Seguridad\Invitacion;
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

    public function mostrar(Request $request, string $token): View|RedirectResponse
    {
        // Primero se valida el enlace: uno inventado no cierra la sesión de nadie.
        $invitacion = $this->invitaciones->buscarVigente($token);

        if ($invitacion === null) {
            return view('acceso.activar', ['variante' => 'invalido']);
        }

        if ($invitacion->usuario->estaActivo()) {
            return $this->sumarTallerACuentaExistente($request, $invitacion, $token);
        }

        // Cuenta nueva: si había otra sesión abierta en este navegador, se cierra antes de activar.
        if ($request->user() !== null) {
            $this->ingreso->salir($request);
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

        // Definir contraseña es solo para cuentas nuevas: a una cuenta que ya
        // existe nunca se le cambia la contraseña desde una invitación.
        if ($invitacion === null || $invitacion->usuario->estaActivo()) {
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
            'esInterno' => $usuario->esInterno(),
        ]);
    }

    /**
     * Quien ya tiene cuenta no crea otra contraseña: acepta con su sesión.
     * Si no la tiene abierta (o es de otra persona), pasa por el ingreso
     * normal —con su código si el dispositivo es nuevo— y vuelve al enlace.
     */
    private function sumarTallerACuentaExistente(Request $request, Invitacion $invitacion, string $token): RedirectResponse
    {
        if ($request->user()?->is($invitacion->usuario)) {
            $this->invitaciones->aceptarConCuentaExistente($invitacion);

            return redirect()->route('acceso.talleres');
        }

        if ($request->user() !== null) {
            $this->ingreso->salir($request);
        }

        redirect()->setIntendedUrl(route('acceso.invitacion', $token));

        return redirect()->route('acceso.ingresar')
            ->with('estado', "Iniciá sesión con {$invitacion->usuario->correo} para sumarte a {$invitacion->taller->nombre}.");
    }
}
