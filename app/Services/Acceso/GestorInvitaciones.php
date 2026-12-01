<?php

namespace App\Services\Acceso;

use App\Enums\AmbitoRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Services\Auditoria\Bitacora;
use App\Services\Comunicacion\Notificador;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invitaciones: no hay registro abierto. Las cuentas nacen de un enlace de
 * un solo uso que llega por correo y lleva a «Activar cuenta».
 */
final class GestorInvitaciones
{
    private const LARGO_TOKEN = 64;

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly Notificador $notificador,
    ) {}

    /**
     * Invita a una persona a un taller con un rol.
     *
     * @throws ValidationException
     */
    public function invitarATaller(Taller $taller, string $correo, Rol $rol, Usuario $invitador, bool $esPrincipal = false): Invitacion
    {
        $correo = mb_strtolower(trim($correo));

        if ($rol->ambito !== AmbitoRol::Taller) {
            throw ValidationException::withMessages(['rol' => 'Ese rol no existe en los talleres.']);
        }

        return DB::transaction(function () use ($taller, $correo, $rol, $invitador, $esPrincipal): Invitacion {
            $usuario = Usuario::withTrashed()->where('correo', $correo)->first();

            if ($usuario?->trashed() || $usuario?->esInterno()) {
                throw ValidationException::withMessages(['correo' => 'Ese correo no se puede invitar a un taller.']);
            }

            $membresia = $usuario === null ? null : $taller->membresias()->where('usuario_id', $usuario->getKey())->first();

            if ($membresia !== null) {
                throw ValidationException::withMessages(['correo' => match ($membresia->estado) {
                    EstadoMembresia::Activo => 'Esa persona ya es parte de tu taller.',
                    EstadoMembresia::Pendiente => 'Esa persona ya tiene una invitación pendiente. Podés reenviársela.',
                    EstadoMembresia::Desactivado => 'Esa persona está desactivada. Reactivala desde la lista.',
                }]);
            }

            $this->exigirCupoDeUsuarios($taller);

            $usuario ??= $this->crearUsuarioPendiente($correo, self::nombreDesdeCorreo($correo), TipoUsuario::Taller);

            $taller->membresias()->create([
                'usuario_id' => $usuario->getKey(),
                'rol_id' => $rol->getKey(),
                'estado' => EstadoMembresia::Pendiente,
                'es_principal' => $esPrincipal,
                'invitado_por_id' => $invitador->getKey(),
            ]);

            $invitacion = $this->emitir($usuario, $rol, $invitador, $taller);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_USUARIO,
                'usuario.invitado',
                "Invitó a {$correo} a {$taller->nombre}",
                "Rol: {$rol->nombre}",
                sujeto: $usuario,
                actor: $invitador,
                tallerId: $taller->getKey(),
            );

            return $invitacion;
        });
    }

    /**
     * Invita a una persona al equipo interno de Crokis.
     *
     * @throws ValidationException
     */
    public function invitarInterno(string $nombre, string $correo, Rol $rol, Usuario $invitador): Invitacion
    {
        $correo = mb_strtolower(trim($correo));

        if ($rol->ambito !== AmbitoRol::Interno) {
            throw ValidationException::withMessages(['rol' => 'Ese rol no existe en el equipo interno.']);
        }

        $dominio = (string) config('crokis.acceso.dominio_interno');

        if ($dominio !== '' && ! str_ends_with($correo, '@'.$dominio)) {
            throw ValidationException::withMessages(['correo' => "El equipo interno usa correos @{$dominio}."]);
        }

        if (Usuario::withTrashed()->where('correo', $correo)->exists()) {
            throw ValidationException::withMessages(['correo' => 'Ya existe una cuenta con ese correo.']);
        }

        return DB::transaction(function () use ($nombre, $correo, $rol, $invitador): Invitacion {
            $usuario = $this->crearUsuarioPendiente($correo, trim($nombre), TipoUsuario::Interno, $rol);
            $invitacion = $this->emitir($usuario, $rol, $invitador);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_INTERNO,
                'interno.invitado',
                "Invitó a {$usuario->nombre} al equipo interno",
                "Rol: {$rol->nombre}",
                sujeto: $usuario,
                actor: $invitador,
            );

            return $invitacion;
        });
    }

    /**
     * Manda un enlace nuevo e invalida el anterior.
     *
     * @throws ValidationException si todavía no pasó el tiempo mínimo entre envíos
     */
    public function reenviar(Usuario $usuario, ?Taller $taller, Usuario $invitador): Invitacion
    {
        $anterior = Invitacion::query()
            ->where('usuario_id', $usuario->getKey())
            ->where('taller_id', $taller?->getKey())
            ->whereNull('aceptada_at')
            ->latest('id')
            ->first();

        if ($anterior === null) {
            throw ValidationException::withMessages(['invitacion' => 'Esa persona no tiene una invitación pendiente.']);
        }

        $espera = (int) config('crokis.acceso.invitacion.segundos_entre_reenvios');

        if ($anterior->revocada_at === null && $anterior->ultimo_envio_at->greaterThan(now()->subSeconds($espera))) {
            throw ValidationException::withMessages(['invitacion' => 'Acabamos de enviarla. Esperá un minuto antes de reenviar.']);
        }

        return DB::transaction(function () use ($anterior, $usuario, $taller, $invitador): Invitacion {
            $anterior->forceFill(['revocada_at' => $anterior->revocada_at ?? now()])->save();

            return $this->emitir($usuario, $anterior->rol, $invitador, $taller, $anterior->envios + 1);
        });
    }

    /**
     * Invitación vigente que corresponde al token del enlace.
     */
    public function buscarVigente(string $token): ?Invitacion
    {
        if (strlen($token) !== self::LARGO_TOKEN) {
            return null;
        }

        $invitacion = Invitacion::query()
            ->with(['usuario', 'taller', 'rol', 'invitadoPor'])
            ->where('token_hash', GestorSesiones::hash($token))
            ->first();

        return $invitacion?->estaVigente() && $invitacion->usuario !== null ? $invitacion : null;
    }

    /**
     * Activa la cuenta: define nombre y contraseña y deja activa la membresía.
     */
    public function aceptar(Invitacion $invitacion, string $nombre, string $password): Usuario
    {
        return DB::transaction(function () use ($invitacion, $nombre, $password): Usuario {
            $usuario = $invitacion->usuario;

            $usuario->forceFill([
                'nombre' => trim($nombre),
                'password' => $password,
                'estado' => EstadoUsuario::Activo,
                'activado_at' => $usuario->activado_at ?? now(),
                'password_cambiada_at' => now(),
            ])->save();

            $taller = $invitacion->taller;

            if ($taller !== null) {
                $membresia = $taller->membresias()->where('usuario_id', $usuario->getKey())->firstOrFail();
                $membresia->forceFill(['estado' => EstadoMembresia::Activo, 'aceptada_at' => now()])->save();

                if ($membresia->es_principal && $taller->estado === EstadoTaller::Pendiente) {
                    $taller->forceFill(['estado' => EstadoTaller::Activo])->save();
                }
            }

            $invitacion->forceFill(['aceptada_at' => now()])->save();

            $this->bitacora->registrar(
                $taller === null ? Bitacora::CATEGORIA_INTERNO : Bitacora::CATEGORIA_USUARIO,
                'usuario.activado',
                "{$usuario->nombre} activó su cuenta",
                sujeto: $usuario,
                actor: $usuario,
                tallerId: $taller?->getKey(),
            );

            if ($invitacion->invitadoPor !== null) {
                $this->notificador->avisar(
                    $invitacion->invitadoPor,
                    tipo: 'usuario.invitacion_aceptada',
                    titulo: "{$usuario->nombre} aceptó tu invitación y ya tiene acceso.",
                    tono: TonoNotificacion::Exito,
                    tallerId: $taller?->getKey(),
                    aviso: 'invitacion_aceptada',
                );
            }

            return $usuario;
        });
    }

    /**
     * «elder.ramirez@gmail.com» → «Elder Ramirez», hasta que la persona escriba su nombre.
     */
    public static function nombreDesdeCorreo(string $correo): string
    {
        $local = Str::before($correo, '@');
        $nombre = Str::title(trim((string) preg_replace('/[._\-+0-9]+/', ' ', $local)));

        return $nombre !== '' ? $nombre : $correo;
    }

    private function emitir(Usuario $usuario, Rol $rol, Usuario $invitador, ?Taller $taller = null, int $envios = 1): Invitacion
    {
        $token = Str::random(self::LARGO_TOKEN);

        $invitacion = Invitacion::query()->create([
            'token_hash' => GestorSesiones::hash($token),
            'usuario_id' => $usuario->getKey(),
            'taller_id' => $taller?->getKey(),
            'rol_id' => $rol->getKey(),
            'invitado_por_id' => $invitador->getKey(),
            'envios' => $envios,
            'ultimo_envio_at' => now(),
            'expira_at' => now()->addDays((int) config('crokis.acceso.invitacion.dias_vigencia')),
        ]);

        $usuario->notify(new InvitacionEnviada($invitacion->load(['taller', 'rol', 'invitadoPor']), $token));

        return $invitacion;
    }

    private function crearUsuarioPendiente(string $correo, string $nombre, TipoUsuario $tipo, ?Rol $rolInterno = null): Usuario
    {
        $usuario = new Usuario(['nombre' => $nombre, 'correo' => $correo]);

        $usuario->forceFill([
            'tipo' => $tipo,
            'estado' => EstadoUsuario::Pendiente,
            'rol_interno_id' => $rolInterno?->getKey(),
        ])->save();

        return $usuario;
    }

    /**
     * @throws ValidationException
     */
    private function exigirCupoDeUsuarios(Taller $taller): void
    {
        $limite = $taller->suscripcionVigente?->plan?->limite_usuarios;

        if ($limite === null) {
            return;
        }

        $ocupados = $taller->membresias()->where('estado', '!=', EstadoMembresia::Desactivado)->count();

        if ($ocupados >= $limite) {
            throw ValidationException::withMessages([
                'correo' => "Tu plan permite hasta {$limite} usuarios. Mejorá tu plan para invitar a más personas.",
            ]);
        }
    }
}
