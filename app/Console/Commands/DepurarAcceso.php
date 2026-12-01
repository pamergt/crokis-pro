<?php

namespace App\Console\Commands;

use App\Models\Seguridad\CodigoVerificacion;
use App\Models\Seguridad\DispositivoConfianza;
use App\Models\Seguridad\IntentoIngreso;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\TokenSesion;
use Illuminate\Console\Command;

/**
 * Borra lo que ya no sirve del acceso: tokens y dispositivos vencidos,
 * códigos usados e intentos viejos. Corre a diario (routes/console.php).
 */
class DepurarAcceso extends Command
{
    private const DIAS_DE_RASTRO = 90;

    protected $signature = 'crokis:depurar-acceso';

    protected $description = 'Elimina tokens de sesión, códigos y dispositivos vencidos';

    public function handle(): int
    {
        $limite = now()->subDays(self::DIAS_DE_RASTRO);

        $borrados = [
            'tokens de sesión' => TokenSesion::query()
                ->where(fn ($consulta) => $consulta->where('expira_at', '<', $limite)->orWhere('revocado_at', '<', $limite))
                ->delete(),
            'dispositivos' => DispositivoConfianza::query()
                ->where(fn ($consulta) => $consulta->where('expira_at', '<', $limite)->orWhere('revocado_at', '<', $limite))
                ->delete(),
            'códigos' => CodigoVerificacion::query()->where('expira_at', '<', now()->subDay())->delete(),
            'invitaciones' => Invitacion::query()->whereNull('aceptada_at')->where('expira_at', '<', $limite)->delete(),
            'intentos de ingreso' => IntentoIngreso::query()->where('created_at', '<', $limite)->delete(),
        ];

        foreach ($borrados as $que => $cuantos) {
            $this->components->twoColumnDetail(ucfirst($que), (string) $cuantos);
        }

        return self::SUCCESS;
    }
}
