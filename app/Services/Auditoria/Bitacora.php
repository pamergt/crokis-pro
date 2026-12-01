<?php

namespace App\Services\Auditoria;

use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Bitácora de acciones sensibles: cambios de rol, invitaciones,
 * desactivaciones, suspensiones, cambios de plan y de contraseña.
 */
final class Bitacora
{
    public const CATEGORIA_ACCESO = 'acceso';

    public const CATEGORIA_USUARIO = 'usuario';

    public const CATEGORIA_INTERNO = 'interno';

    public const CATEGORIA_TALLER = 'taller';

    public const CATEGORIA_PLAN = 'plan';

    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly Request $request,
        private readonly GestorSesiones $sesiones,
    ) {}

    /**
     * @param  array<string, mixed>  $datos  valores antes/después u otro contexto útil
     */
    public function registrar(
        string $categoria,
        string $evento,
        string $descripcion,
        ?string $detalle = null,
        ?Model $sujeto = null,
        array $datos = [],
        ?Usuario $actor = null,
        ?int $tallerId = null,
    ): RegistroAuditoria {
        $actor ??= Auth::user();

        // Mientras alguien del equipo interno está «dentro» de un taller, lo que
        // hace queda a SU nombre —no al del dueño—, y se anota a quién representaba.
        $impersonador = $this->sesiones->impersonadorDe($this->request);

        if ($impersonador !== null && ! $impersonador->is($actor)) {
            $datos['impersonando'] = $actor?->nombre;
            $detalle = trim('Como '.($actor?->nombre ?? 'el dueño').'. '.$detalle);
            $actor = $impersonador;
        }

        return RegistroAuditoria::query()->create([
            'taller_id' => $tallerId ?? $this->contexto->tallerId(),
            'usuario_id' => $actor?->getKey(),
            'actor_nombre' => $actor?->nombre,
            'categoria' => $categoria,
            'evento' => $evento,
            'descripcion' => Str::limit($descripcion, 255, ''),
            'detalle' => $detalle !== null ? Str::limit($detalle, 500, '') : null,
            'sujeto_tipo' => $sujeto?->getMorphClass(),
            'sujeto_id' => $sujeto?->getKey(),
            'datos' => $datos === [] ? null : $datos,
            'ip' => $this->request->ip(),
            'agente_usuario' => Str::limit((string) $this->request->userAgent(), 500, ''),
        ]);
    }
}
