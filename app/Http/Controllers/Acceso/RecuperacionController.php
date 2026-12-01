<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\RestablecerPassword;
use App\Rules\PasswordSegura;
use App\Services\Usuarios\GestorCuenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

use function Illuminate\Support\defer;

/**
 * Recuperar contraseña: correo → enlace → contraseña nueva.
 *
 * La respuesta es la misma exista o no la cuenta: nunca se confirma si un
 * correo está registrado.
 */
final class RecuperacionController extends Controller
{
    public function __construct(private readonly GestorCuenta $cuenta) {}

    public function solicitar(): View
    {
        return view('acceso.recuperar', ['paso' => 'solicitar']);
    }

    public function enviar(Request $request): RedirectResponse
    {
        $datos = $request->validate(
            ['correo' => ['required', 'string', 'email:rfc', 'max:190']],
            ['correo.*' => 'Escribí un correo válido, por ejemplo nombre@taller.com'],
        );

        $correo = mb_strtolower(trim($datos['correo']));

        // La búsqueda y el envío corren después de responder: así el tiempo de
        // respuesta es el mismo exista o no la cuenta. Solo las cuentas activas
        // reciben enlace, y el broker ya limita un envío por minuto.
        defer(static function () use ($correo): void {
            if (Usuario::query()->where('correo', $correo)->first()?->estaActivo()) {
                Password::broker()->sendResetLink(
                    ['correo' => $correo],
                    static fn (Usuario $destino, string $token) => $destino->notify(new RestablecerPassword($token)),
                );
            }
        });

        return redirect()->route('acceso.recuperar.enviado')->with('acceso.correo_recuperacion', $correo);
    }

    public function enviado(Request $request): View|RedirectResponse
    {
        $correo = $request->session()->get('acceso.correo_recuperacion');

        if (! is_string($correo)) {
            return redirect()->route('acceso.recuperar');
        }

        $request->session()->keep('acceso.correo_recuperacion');

        return view('acceso.recuperar', [
            'paso' => 'enviado',
            'correo' => $correo,
            // El broker no manda otro enlace antes de este plazo: el contador de «Reenviar» espera lo mismo.
            'segundosParaReenviar' => (int) config('auth.passwords.usuarios.throttle'),
        ]);
    }

    public function definir(Request $request, string $token): View
    {
        $correo = $request->query('correo');
        $correo = is_string($correo) ? mb_strtolower(trim($correo)) : '';
        $usuario = Usuario::query()->where('correo', $correo)->first();

        $valido = $usuario !== null
            && $usuario->estaActivo()
            && Password::broker()->tokenExists($usuario, $token);

        return view('acceso.recuperar', [
            'paso' => $valido ? 'definir' : 'invalido',
            'token' => $token,
            'correo' => $correo,
        ]);
    }

    public function guardar(Request $request): RedirectResponse|View
    {
        $datos = $request->validate([
            'token' => ['required', 'string'],
            'correo' => ['required', 'string', 'email:rfc'],
            'password' => ['required', 'string', new PasswordSegura, 'confirmed'],
        ], [
            'password.required' => 'Escribí una contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $estado = Password::broker()->reset(
            [
                'correo' => mb_strtolower(trim($datos['correo'])),
                'token' => $datos['token'],
                'password' => $datos['password'],
            ],
            fn (Usuario $usuario, string $password) => $this->cuenta->restablecerPassword($usuario, $password),
        );

        if ($estado !== Password::PASSWORD_RESET) {
            return view('acceso.recuperar', ['paso' => 'invalido']);
        }

        return redirect()->route('acceso.restablecer.listo');
    }

    public function listo(): View
    {
        return view('acceso.recuperar', ['paso' => 'listo']);
    }
}
