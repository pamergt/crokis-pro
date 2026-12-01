<?php

namespace App\Services\Inventario;

use App\Enums\EstadoDeInsumo;
use App\Enums\EstadoMembresia;
use App\Enums\TonoNotificacion;
use App\Models\Inventario\Insumo;
use App\Models\Seguridad\Membresia;
use App\Services\Comunicacion\Notificador;
use Illuminate\Support\Str;

/**
 * El aviso de la campana cuando un movimiento deja un insumo en su punto de
 * reorden o debajo. Le llega a quien administra el inventario (permiso
 * `inventario.gestionar`) y cada persona puede apagarlo en Mi cuenta
 * («Stock bajo»). Avisa una vez, al caer: no mientras siga igual de bajo.
 */
final class AvisosDeStock
{
    public const TIPO = 'inventario.stock_bajo';

    public const AVISO = 'stock_bajo';

    public function __construct(private readonly Notificador $notificador) {}

    /**
     * @param  EstadoDeInsumo  $antes  cómo estaba el insumo antes del movimiento; `$insumo` ya trae la existencia nueva
     */
    public function alCambiar(Insumo $insumo, EstadoDeInsumo $antes): void
    {
        $ahora = $insumo->estado();

        if (! $insumo->avisar_reorden || ! $ahora->mereceAvisoDesde($antes)) {
            return;
        }

        $nombre = Str::lcfirst($insumo->nombre);
        $titulo = $ahora === EstadoDeInsumo::Agotado
            ? "Se agotó {$nombre}."
            : "Queda poco stock de {$nombre} ({$insumo->nivel()}).";

        $destinatarios = Membresia::query()
            ->where('taller_id', $insumo->taller_id)
            ->where('estado', EstadoMembresia::Activo)
            ->with(['usuario', 'rol'])
            ->get()
            ->filter(static fn (Membresia $membresia): bool => $membresia->rol->permite('inventario.gestionar'))
            ->pluck('usuario')
            ->unique('id');

        foreach ($destinatarios as $usuario) {
            $this->notificador->avisar(
                $usuario,
                tipo: self::TIPO,
                titulo: $titulo,
                tono: $ahora === EstadoDeInsumo::Agotado ? TonoNotificacion::Alerta : TonoNotificacion::Aviso,
                tallerId: $insumo->taller_id,
                url: route('taller.inventario'),
                datos: ['insumo' => $insumo->uuid],
                aviso: self::AVISO,
            );
        }
    }
}
