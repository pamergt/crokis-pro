<?php

namespace App\Services\Comunicacion;

use App\Enums\TonoNotificacion;
use App\Models\Comunicacion\Notificacion;
use App\Models\Comunicacion\PreferenciaNotificacion;
use App\Models\Seguridad\Usuario;

/**
 * Deja avisos en la campana, respetando lo que cada persona eligió recibir.
 */
final class Notificador
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function avisar(
        Usuario $usuario,
        string $tipo,
        string $titulo,
        TonoNotificacion $tono = TonoNotificacion::Info,
        ?int $tallerId = null,
        ?string $url = null,
        array $datos = [],
        ?string $aviso = null,
    ): ?Notificacion {
        if ($aviso !== null && ! $this->quiereEnApp($usuario, $aviso)) {
            return null;
        }

        return Notificacion::query()->create([
            'usuario_id' => $usuario->getKey(),
            'taller_id' => $tallerId,
            'tipo' => $tipo,
            'tono' => $tono,
            'titulo' => $titulo,
            'url' => $url,
            'datos' => $datos === [] ? null : $datos,
        ]);
    }

    public function quiereEnApp(Usuario $usuario, string $aviso): bool
    {
        return $this->preferencia($usuario, $aviso)['en_app'];
    }

    public function quierePorCorreo(Usuario $usuario, string $aviso): bool
    {
        return $this->preferencia($usuario, $aviso)['por_correo'];
    }

    /**
     * Preferencia guardada o, si no hay, la que trae el aviso por defecto.
     *
     * @return array{en_app: bool, por_correo: bool}
     */
    public function preferencia(Usuario $usuario, string $aviso): array
    {
        $guardada = PreferenciaNotificacion::query()
            ->where('usuario_id', $usuario->getKey())
            ->where('aviso', $aviso)
            ->first();

        $defecto = config("avisos.catalogo.{$aviso}", []);

        return [
            'en_app' => $guardada?->en_app ?? (bool) ($defecto['en_app'] ?? true),
            'por_correo' => $guardada?->por_correo ?? (bool) ($defecto['por_correo'] ?? false),
        ];
    }
}
