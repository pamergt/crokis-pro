<?php

namespace App\Services\Taller\Onboarding;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorInvitaciones;
use Illuminate\Validation\ValidationException;

/**
 * El paso «Equipo»: las invitaciones por correo con un rol. Las reglas (cupo
 * de usuarios del plan, correos que ya son del taller…) son las de
 * `GestorInvitaciones`; este paso solo las manda en lote.
 *
 * Quien llama ya comprobó `usuarios.gestionar`.
 */
final class EquipoDelAsistente
{
    /**
     * Roles que se pueden invitar desde el asistente (el dueño no): clave → cómo los llama el diseño.
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'gerente' => 'Gerente / Producción',
        'ventas' => 'Ventas / Recepción',
        'operario' => 'Operario',
    ];

    public function __construct(private readonly GestorInvitaciones $invitaciones) {}

    /**
     * Manda cada invitación; una que falla no detiene a las demás.
     *
     * @param  list<array{correo: string, rol: string}>  $invitaciones
     * @return array{enviadas: list<string>, errores: array<string, string>} Correos enviados y, por correo, por qué no se pudo.
     */
    public function enviar(Taller $taller, array $invitaciones, Usuario $actor): array
    {
        $enviadas = [];
        $errores = [];

        foreach ($invitaciones as $invitacion) {
            try {
                $this->invitaciones->invitarATaller(
                    $taller,
                    $invitacion['correo'],
                    Rol::porClave(ClaveRol::from($invitacion['rol'])),
                    $actor,
                );

                $enviadas[] = $invitacion['correo'];
            } catch (ValidationException $error) {
                $errores[$invitacion['correo']] = (string) collect($error->errors())->flatten()->first();
            }
        }

        return ['enviadas' => $enviadas, 'errores' => $errores];
    }

    /**
     * Personas a las que el taller invitó (o ya aceptaron): lo que cuenta el resumen final.
     */
    public function invitadas(Taller $taller): int
    {
        return $taller->membresias()
            ->where('es_principal', false)
            ->where('estado', '!=', EstadoMembresia::Desactivado)
            ->count();
    }
}
