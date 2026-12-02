<?php

namespace App\Console\Commands;

use App\Services\Auditoria\Bitacora;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Depura de la bitácora lo que ya pasó el plazo de retención (24 meses por defecto, nunca menos de 12).
 *
 * La bitácora es de solo inserción: la base rechaza cualquier DELETE salvo el de este comando, que
 * lo declara en su propia transacción y solo alcanza filas de más de 12 meses. Deja una fila que
 * dice cuántos registros depuró.
 */
class DepurarBitacora extends Command
{
    /** Lo mínimo que la base deja depurar, y lo mínimo que acepta la configuración. */
    private const MESES_MINIMOS = 12;

    private const LOTE = 5000;

    protected $signature = 'crokis:depurar-bitacora {--meses= : Meses de retención (por defecto, el de la configuración)}';

    protected $description = 'Elimina de la bitácora los registros que pasaron el plazo de retención';

    public function handle(Bitacora $bitacora): int
    {
        $meses = max(self::MESES_MINIMOS, (int) ($this->option('meses') ?: config('crokis.auditoria.meses_de_retencion')));
        $limite = now()->subMonths($meses);
        $borrados = 0;

        do {
            $lote = DB::transaction(function () use ($limite): int {
                // Declara la depuración solo dentro de esta transacción: al terminar, la base vuelve a ser de solo inserción.
                DB::select("select set_config('app.depurando_bitacora', 'si', true)");

                return DB::delete(
                    'delete from auditoria.registros where id in (select id from auditoria.registros where created_at < ? order by id limit '.self::LOTE.')',
                    [$limite],
                );
            });

            $borrados += $lote;
        } while ($lote === self::LOTE);

        if ($borrados > 0) {
            $bitacora->registrar(
                'plataforma',
                'bitacora.depurada',
                "Depuró {$borrados} registros de la bitácora",
                "Anteriores al {$limite->toDateString()} ({$meses} meses de retención).",
                datos: ['registros' => $borrados, 'meses' => $meses],
            );
        }

        $this->components->info("Registros depurados: {$borrados} (retención de {$meses} meses).");

        return self::SUCCESS;
    }
}
