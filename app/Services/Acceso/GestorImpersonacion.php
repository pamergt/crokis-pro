<?php

namespace App\Services\Acceso;

use App\Enums\EstadoTaller;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Services\Comunicacion\Notificador;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * «Entrar como este taller»: el equipo interno de Crokis trabaja dentro de un
 * taller con la identidad de su Dueño, para dar soporte.
 *
 * Reglas que hacen que sea seguro:
 *  - exige permiso (`admin.talleres.entrar_como`) y un motivo escrito;
 *  - es una sesión propia, de 60 minutos duros (no se renueva con el uso),
 *    atada al taller y a quien la inició, y revocable desde el servidor;
 *  - si quien la inició deja de estar activo, la sesión deja de valer;
 *  - todo lo que se hace queda a nombre de quien del equipo interno está detrás
 *    (ver Bitacora), y el Dueño recibe un aviso en su campana;
 *  - mientras dura no se pueden cambiar credenciales ni administrar al equipo
 *    (ver GestorSesiones::exigirSesionPropia);
 *  - hay un banner permanente con la salida.
 */
final class GestorImpersonacion
{
    public const MINUTOS = 60;

    public const CATEGORIA_BITACORA = 'impersonacion';

    private const MOTIVO_MINIMO = 5;

    private const MOTIVO_MAXIMO = 200;

    public function __construct(
        private readonly GestorSesiones $sesiones,
        private readonly Bitacora $bitacora,
        private readonly Notificador $notificador,
    ) {}

    /**
     * Abre la sesión de impersonación.
     *
     * @return string URL del workspace a la que hay que llevar a la persona
     *
     * @throws AuthorizationException si no tiene permiso
     * @throws ValidationException si el taller o el motivo no corresponden
     */
    public function iniciar(Usuario $interno, Taller $taller, string $motivo, Request $request): string
    {
        if (! $interno->esInterno() || ! Gate::forUser($interno)->allows('admin.talleres.entrar_como')) {
            throw new AuthorizationException('No podés entrar como un taller.');
        }

        if ($this->sesiones->impersonadorDe($request) !== null) {
            throw ValidationException::withMessages(['impersonacion' => 'Ya estás dentro de un taller. Salí primero.']);
        }

        $motivo = trim($motivo);

        if (mb_strlen($motivo) < self::MOTIVO_MINIMO || mb_strlen($motivo) > self::MOTIVO_MAXIMO) {
            throw ValidationException::withMessages(['motivo' => 'Contá en pocas palabras por qué entrás (entre '.self::MOTIVO_MINIMO.' y '.self::MOTIVO_MAXIMO.' caracteres).']);
        }

        if ($taller->estado === EstadoTaller::Suspendido) {
            throw ValidationException::withMessages(['taller' => 'El taller está suspendido. Reactivalo antes de entrar.']);
        }

        $dueno = $this->duenoActivo($taller);

        DB::transaction(function () use ($interno, $taller, $dueno, $motivo, $request): void {
            // Se anota ANTES de cambiar de identidad: todavía es la sesión del equipo interno.
            $this->bitacora->registrar(
                self::CATEGORIA_BITACORA,
                'impersonacion.iniciada',
                "Entró como {$taller->nombre}",
                "Motivo: {$motivo}",
                sujeto: $taller,
                datos: ['motivo' => $motivo, 'dueno' => $dueno->nombre, 'minutos' => self::MINUTOS],
                actor: $interno,
                tallerId: $taller->getKey(),
            );

            // La sesión del equipo interno se cierra: al salir se abre una nueva, sin volver a pedir código.
            $this->sesiones->revocarActual($request, GestorSesiones::MOTIVO_IMPERSONACION);

            $request->session()->regenerate();
            $request->session()->put(ServicioIngreso::SESION_TALLER, $taller->getKey());

            $this->sesiones->emitirImpersonacion($dueno, $interno, $taller->getKey(), $motivo, $request, self::MINUTOS);

            $this->notificador->avisar(
                $dueno,
                tipo: 'acceso.impersonacion',
                titulo: "{$interno->nombre}, del equipo de Crokis, entró a {$taller->nombre} para ayudarte. Motivo: {$motivo}.",
                tono: TonoNotificacion::Aviso,
                tallerId: $taller->getKey(),
            );
        });

        return route('taller.inicio');
    }

    /**
     * Cierra la impersonación y devuelve a la persona a su panel.
     *
     * @return string URL a la que hay que llevarla
     *
     * @throws ValidationException si la sesión no es de impersonación
     */
    public function terminar(Request $request): string
    {
        $token = $this->sesiones->tokenDe($request);
        $interno = $token?->esImpersonacion() ? $token->impersonador : null;

        if ($token === null || $interno === null) {
            throw ValidationException::withMessages(['impersonacion' => 'No estás dentro de ningún taller.']);
        }

        $taller = Taller::query()->find($token->impersonacion_taller_id);
        $minutos = (int) max(0, $token->created_at->diffInMinutes(now()));

        DB::transaction(function () use ($token, $interno, $taller, $minutos, $request): void {
            $this->bitacora->registrar(
                self::CATEGORIA_BITACORA,
                'impersonacion.terminada',
                'Salió de '.($taller?->nombre ?? 'un taller'),
                "Estuvo {$minutos} min.",
                sujeto: $taller,
                datos: ['minutos' => $minutos, 'motivo' => $token->impersonacion_motivo],
                actor: $interno,
                tallerId: $taller?->getKey(),
            );

            $this->sesiones->revocar($token, GestorSesiones::MOTIVO_IMPERSONACION);

            $request->session()->regenerate();
            $request->session()->forget(ServicioIngreso::SESION_TALLER);

            if ($interno->estaActivo()) {
                $this->sesiones->emitir($interno, $request, recordar: false);
            }
        });

        if (! $interno->estaActivo()) {
            return route('acceso.ingresar');
        }

        return $taller !== null && Route::has('admin.talleres.detalle')
            ? route('admin.talleres.detalle', $taller->uuid)
            : route('admin.inicio');
    }

    /**
     * El Dueño principal del taller, con la cuenta y la membresía activas.
     *
     * @throws ValidationException
     */
    private function duenoActivo(Taller $taller): Usuario
    {
        $dueno = Membresia::query()
            ->with('usuario')
            ->where('taller_id', $taller->getKey())
            ->where('es_principal', true)
            ->activas()
            ->first()?->usuario;

        if ($dueno === null || ! $dueno->estaActivo() || ! $dueno->esDeTaller()) {
            throw ValidationException::withMessages(['taller' => 'El taller todavía no tiene un dueño con la cuenta activa.']);
        }

        return $dueno;
    }
}
