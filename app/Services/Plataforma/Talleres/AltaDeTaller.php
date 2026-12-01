<?php

namespace App\Services\Plataforma\Talleres;

use App\Enums\CicloDeSuscripcion;
use App\Enums\ClaveRol;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Auditoria\Bitacora;
use App\Services\Plataforma\Planes\CambioDePlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta de un taller. En Crokis no hay registro abierto: lo crea el equipo, con
 * su plan y el usuario que será su Dueño. El taller queda «pendiente» hasta
 * que el dueño activa su cuenta con el enlace que le llega por correo
 * (ver GestorInvitaciones::aceptar). Quien llama ya comprobó
 * `admin.talleres.gestionar`.
 */
final class AltaDeTaller
{
    public function __construct(
        private readonly CambioDePlan $planes,
        private readonly GestorInvitaciones $invitaciones,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Todo o nada: el taller, su suscripción, la cuenta del dueño, su
     * invitación y la bitácora se guardan juntos.
     *
     * @throws ValidationException si el correo no se puede invitar a un taller
     */
    public function crear(DatosDeAlta $datos, Usuario $actor): Taller
    {
        $rolDueno = Rol::porClave(ClaveRol::Dueno);

        return DB::transaction(function () use ($datos, $actor, $rolDueno): Taller {
            $taller = new Taller([
                'nombre' => $datos->nombre,
                'departamento' => $datos->departamento,
                'municipio_zona' => $datos->zona,
            ]);

            $taller->forceFill(['estado' => EstadoTaller::Pendiente, 'creado_por_id' => $actor->getKey()])->save();

            $this->planes->abrir($taller, $datos->plan, CicloDeSuscripcion::from($datos->ciclo));
            $this->prepararAlDueno($datos);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'taller.creado',
                "Creó el taller {$taller->nombre}",
                'Plan inicial: '.FormatoDeTaller::etiquetaDePlan($datos->plan).' ('.Suscripcion::CICLOS[$datos->ciclo].'). Dueño: '.mb_strtolower($datos->correo),
                sujeto: $taller,
                actor: $actor,
                tallerId: $taller->getKey(),
            );

            // Última, porque envía el correo: si algo anterior falla, no sale ningún enlace.
            $this->invitaciones->invitarATaller($taller, $datos->correo, $rolDueno, $actor, esPrincipal: true);

            return $taller;
        });
    }

    /**
     * Deja lista la cuenta pendiente del dueño con el nombre que escribió el
     * equipo, antes de la invitación: así el correo ya lo saluda por su nombre
     * y no por el que se deduce del correo. Si la persona ya tiene cuenta, se
     * respeta tal cual (puede ser dueña de varios talleres).
     */
    private function prepararAlDueno(DatosDeAlta $datos): void
    {
        $correo = mb_strtolower(trim($datos->correo));

        if (Usuario::withTrashed()->where('correo', $correo)->exists()) {
            return;
        }

        $usuario = new Usuario(['nombre' => $datos->dueno, 'correo' => $correo]);

        $usuario->forceFill(['tipo' => TipoUsuario::Taller, 'estado' => EstadoUsuario::Pendiente])->save();
    }
}
