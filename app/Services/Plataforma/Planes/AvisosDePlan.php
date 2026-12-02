<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Enums\TonoNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Notifications\Plataforma\AvisoDeCobro;
use App\Services\Comunicacion\Notificador;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Los avisos de la campana que nacen de un cambio de plan: al equipo de Crokis
 * que gestiona planes cuando un taller pide o retira un cambio, y al taller
 * (a quienes manejan su facturación: hoy, el Dueño) cuando se confirma o se
 * rechaza. No son de los que se apagan en Mi cuenta: llegan siempre.
 *
 * Los avisos del cobro recurrente (renovación próxima, factura, pago vencido, pago
 * confirmado) además salen por correo (`$porCorreo`, ver `AvisoDeCobro`).
 */
final class AvisosDePlan
{
    private const PERMISO_DEL_EQUIPO = 'admin.planes.gestionar';

    private const PERMISO_DEL_TALLER = 'facturacion.gestionar';

    public function __construct(
        private readonly Notificador $notificador,
        private readonly ContextoTaller $contexto,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function alEquipo(string $tipo, string $titulo, TonoNotificacion $tono = TonoNotificacion::Info, array $datos = []): void
    {
        $url = route('admin.planes', ['pestana' => 'suscripciones']);

        foreach ($this->quienesGestionanPlanes() as $persona) {
            $this->notificador->avisar($persona, $tipo, $titulo, $tono, url: $url, datos: $datos);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  bool  $porCorreo  también por correo; si el correo falla se reporta y no frena al resto
     */
    public function alTaller(Taller $taller, string $tipo, string $titulo, TonoNotificacion $tono = TonoNotificacion::Info, array $datos = [], bool $porCorreo = false): void
    {
        $url = route('taller.configuracion', ['seccion' => 'plan']);

        foreach ($this->quienesManejanLaFacturacion($taller) as $persona) {
            $this->notificador->avisar($persona, $tipo, $titulo, $tono, tallerId: $taller->getKey(), url: $url, datos: $datos);

            if ($porCorreo) {
                $this->enviarCorreo($persona, new AvisoDeCobro($tipo, $taller->getKey(), $titulo));
            }
        }
    }

    private function enviarCorreo(Usuario $persona, AvisoDeCobro $correo): void
    {
        try {
            $persona->notify($correo);
        } catch (Throwable $excepcion) {
            report($excepcion);
        }
    }

    /**
     * Las cuentas internas activas cuyo rol gestiona planes. Son cuentas de
     * Crokis, sin taller: se buscan con el ámbito de la plataforma.
     *
     * @return Collection<int, Usuario>
     */
    private function quienesGestionanPlanes(): Collection
    {
        return $this->contexto->comoPlataforma(
            fn (): Collection => Usuario::query()
                ->where('tipo', TipoUsuario::Interno)
                ->where('estado', EstadoUsuario::Activo)
                ->whereHas('rolInterno.permisos', fn (Builder $permisos) => $permisos->where('clave', self::PERMISO_DEL_EQUIPO))
                ->orderBy('id')
                ->get(),
        );
    }

    /**
     * @return Collection<int, Usuario>
     */
    private function quienesManejanLaFacturacion(Taller $taller): Collection
    {
        return $taller->membresias()
            ->with(['usuario', 'rol'])
            ->where('estado', EstadoMembresia::Activo)
            ->orderBy('id')
            ->get()
            ->filter(fn ($membresia): bool => $membresia->rol->permite(self::PERMISO_DEL_TALLER) && ! $membresia->usuario->trashed())
            ->pluck('usuario')
            ->unique('id')
            ->values();
    }
}
