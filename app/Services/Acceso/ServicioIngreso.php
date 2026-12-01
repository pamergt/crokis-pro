<?php

namespace App\Services\Acceso;

use App\Enums\TonoNotificacion;
use App\Models\Seguridad\DispositivoConfianza;
use App\Models\Seguridad\IntentoIngreso;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\Notificador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Orquesta el inicio de sesión:
 *
 *  1. correo + contraseña, con bloqueo por intentos;
 *  2. si el navegador no es de confianza, código de 6 dígitos al correo;
 *  3. token de sesión y, para talleres, elección del taller.
 */
final class ServicioIngreso
{
    public const SESION_PENDIENTE = 'acceso.pendiente';

    public const SESION_TALLER = 'acceso.taller_id';

    public function __construct(
        private readonly GestorSesiones $sesiones,
        private readonly GestorDispositivos $dispositivos,
        private readonly GestorCodigos $codigos,
        private readonly Notificador $notificador,
    ) {}

    /**
     * Paso 1: valida correo y contraseña.
     */
    public function intentar(string $correo, string $password, bool $recordar, Request $request): ResultadoIngreso
    {
        $correo = mb_strtolower(trim($correo));
        $maximos = (int) config('crokis.acceso.intentos_maximos');

        $usuario = Usuario::query()->where('correo', $correo)->first();
        $dispositivo = $usuario === null ? null : $this->dispositivos->confiable($usuario, $request);

        // El bloqueo se lleva por correo. Quien entra desde un dispositivo de
        // confianza de esa cuenta tiene su propio contador: así nadie puede
        // dejar afuera a una persona equivocándose a propósito con su correo.
        $clave = $dispositivo === null
            ? self::claveDeBloqueo($correo)
            : 'acceso:ingreso:dispositivo:'.$dispositivo->getKey();

        if (RateLimiter::tooManyAttempts($clave, $maximos)) {
            return ResultadoIngreso::bloqueado(RateLimiter::availableIn($clave));
        }

        $motivo = $this->motivoDeRechazo($usuario, $password);

        if ($motivo !== null) {
            RateLimiter::hit($clave, (int) config('crokis.acceso.minutos_bloqueo') * 60);
            $this->anotarIntento($correo, $usuario, false, $motivo, $request);

            return RateLimiter::tooManyAttempts($clave, $maximos)
                ? ResultadoIngreso::bloqueado(RateLimiter::availableIn($clave))
                : ResultadoIngreso::credencialesInvalidas();
        }

        RateLimiter::clear($clave);

        if (Hash::needsRehash((string) $usuario->password)) {
            $usuario->forceFill(['password' => $password])->save();
        }

        if ($dispositivo !== null) {
            $this->completar($usuario, $recordar, $request, $dispositivo, dispositivoNuevo: false);

            return ResultadoIngreso::completado($usuario);
        }

        $request->session()->put(self::SESION_PENDIENTE, [
            'usuario_id' => $usuario->getKey(),
            'recordar' => $recordar,
            'vence' => now()->addMinutes((int) config('crokis.acceso.minutos_ingreso_pendiente'))->getTimestamp(),
        ]);

        $this->codigos->enviar($usuario, $request);

        return ResultadoIngreso::requiereCodigo($usuario);
    }

    /**
     * Persona que ya pasó la contraseña y espera el código, si la hay.
     */
    public function usuarioPendiente(Request $request): ?Usuario
    {
        $pendiente = $request->session()->get(self::SESION_PENDIENTE);

        if (! is_array($pendiente) || ($pendiente['vence'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::SESION_PENDIENTE);

            return null;
        }

        $usuario = Usuario::query()->find($pendiente['usuario_id'] ?? null);

        return $usuario?->estaActivo() ? $usuario : null;
    }

    /**
     * Paso 2: valida el código de 6 dígitos y confía en el dispositivo.
     */
    public function verificarCodigo(string $codigo, Request $request): ResultadoIngreso
    {
        $usuario = $this->usuarioPendiente($request);

        if ($usuario === null) {
            return ResultadoIngreso::ingresoVencido();
        }

        if (! $this->codigos->verificar($usuario, $codigo)) {
            $this->anotarIntento($usuario->correo, $usuario, false, 'codigo_invalido', $request);

            // Sin código vigente (venció o se agotaron los intentos) hay que volver a empezar.
            if ($this->codigos->vigente($usuario) === null) {
                $request->session()->forget(self::SESION_PENDIENTE);

                return ResultadoIngreso::ingresoVencido();
            }

            return ResultadoIngreso::codigoInvalido();
        }

        $recordar = (bool) ($request->session()->get(self::SESION_PENDIENTE)['recordar'] ?? false);
        $dispositivo = $this->dispositivos->confiar($usuario, $request);

        $this->completar($usuario, $recordar, $request, $dispositivo, dispositivoNuevo: true);

        return ResultadoIngreso::completado($usuario);
    }

    /**
     * Abre la sesión de quien acaba de activar su cuenta desde el enlace de
     * invitación. El enlace llegó a su correo, que es la misma prueba que da
     * el código: el navegador queda como dispositivo de confianza.
     */
    public function ingresarTrasActivar(Usuario $usuario, Request $request): void
    {
        $dispositivo = $this->dispositivos->confiar($usuario, $request);

        $this->completar($usuario, recordar: false, request: $request, dispositivo: $dispositivo, dispositivoNuevo: false);
    }

    /**
     * Reenvía el código a quien espera el segundo paso.
     *
     * @return int segundos que faltan para poder pedir otro (0 = se envió)
     */
    public function reenviarCodigo(Request $request): int
    {
        $usuario = $this->usuarioPendiente($request);

        if ($usuario === null) {
            return 0;
        }

        $this->codigos->enviar($usuario, $request);

        return $this->codigos->segundosParaReenviar($usuario);
    }

    public function salir(Request $request): void
    {
        $this->sesiones->revocarActual($request);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Auth::forgetUser();
    }

    /**
     * Guarda el taller con el que la persona va a trabajar.
     */
    public function elegirTaller(Membresia $membresia, Request $request): void
    {
        $request->session()->put(self::SESION_TALLER, $membresia->taller_id);
        $membresia->forceFill(['ultimo_acceso_at' => now()])->save();
    }

    /**
     * Ruta a la que va la persona recién autenticada.
     */
    public function destino(Usuario $usuario, Request $request): string
    {
        if ($usuario->esInterno()) {
            return route('admin.inicio');
        }

        $membresias = $usuario->membresiasVigentes()->get();

        if ($membresias->count() === 1) {
            $this->elegirTaller($membresias->first(), $request);

            return route('taller.inicio');
        }

        return route('acceso.talleres');
    }

    /**
     * Desbloquea un correo antes de que termine la espera (lo usa un administrador).
     */
    public static function desbloquear(string $correo): void
    {
        RateLimiter::clear(self::claveDeBloqueo(mb_strtolower(trim($correo))));
    }

    public static function claveDeBloqueo(string $correo): string
    {
        return 'acceso:ingreso:'.hash('sha256', $correo);
    }

    /**
     * Nulo si puede entrar. La comprobación de contraseña se ejecuta siempre,
     * exista o no la cuenta, para que el tiempo de respuesta no la delate.
     */
    private function motivoDeRechazo(?Usuario $usuario, string $password): ?string
    {
        $hash = $usuario?->password ?? $this->hashSenuelo();
        $coincide = Hash::check($password, $hash);

        return match (true) {
            $usuario === null => 'correo_desconocido',
            $usuario->password === null => 'cuenta_sin_activar',
            ! $coincide => 'password_incorrecta',
            ! $usuario->estaActivo() => 'cuenta_'.$usuario->estado->value,
            $usuario->esDeTaller() && ! $usuario->membresiasVigentes()->exists() => 'sin_taller_activo',
            default => null,
        };
    }

    private function completar(
        Usuario $usuario,
        bool $recordar,
        Request $request,
        DispositivoConfianza $dispositivo,
        bool $dispositivoNuevo,
    ): void {
        $primerIngreso = $usuario->ultimo_ingreso_at === null;

        $request->session()->forget(self::SESION_PENDIENTE);
        $request->session()->regenerate();

        $this->sesiones->emitir($usuario, $request, $recordar, $dispositivo);

        $usuario->forceFill([
            'ultimo_ingreso_at' => now(),
            'ultimo_ingreso_ip' => $request->ip(),
        ])->save();

        Auth::setUser($usuario);

        $this->anotarIntento($usuario->correo, $usuario, true, null, $request);

        if ($dispositivoNuevo && ! $primerIngreso) {
            $this->notificador->avisar(
                $usuario,
                tipo: 'acceso.dispositivo_nuevo',
                titulo: "Iniciaste sesión desde un dispositivo nuevo: {$dispositivo->nombre}.",
                tono: TonoNotificacion::Aviso,
            );
        }
    }

    private function anotarIntento(string $correo, ?Usuario $usuario, bool $exitoso, ?string $motivo, Request $request): void
    {
        IntentoIngreso::query()->create([
            'correo' => Str::limit($correo, 190, ''),
            'usuario_id' => $usuario?->getKey(),
            'exitoso' => $exitoso,
            'motivo' => $motivo,
            'ip' => $request->ip(),
            'agente_usuario' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);
    }

    private function hashSenuelo(): string
    {
        return Cache::rememberForever('acceso:hash-senuelo', static fn (): string => Hash::make(Str::random(40)));
    }
}
