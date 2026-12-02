<?php

namespace App\Console\Commands;

use App\Services\Pedidos\AvisosDeVencimiento;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Avisa de los pedidos que vencen en dos días y de los que ya se atrasaron.
 * Corre cada mañana (routes/console.php); las reglas están en
 * {@see AvisosDeVencimiento}. Se puede repetir sin avisar dos veces.
 */
class AvisarVencimientos extends Command
{
    protected $signature = 'crokis:avisar-vencimientos
        {--fecha= : Día a procesar, AAAA-MM-DD (para pruebas y reprocesos; sin él, hoy en cada taller)}
        {--taller= : uuid de un solo taller (sin él, todos los activos)}';

    protected $description = 'Avisa de los pedidos por vencer y atrasados de cada taller activo';

    public function handle(AvisosDeVencimiento $avisos): int
    {
        $opciones = Validator::make($this->options(), [
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'taller' => ['nullable', 'uuid'],
        ], [
            'fecha.date_format' => 'La fecha tiene que ser un día válido con el formato AAAA-MM-DD.',
            'taller.uuid' => 'El taller se indica con su uuid.',
        ]);

        if ($opciones->fails()) {
            foreach ($opciones->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::INVALID;
        }

        $fecha = $this->option('fecha');
        $taller = $this->option('taller');

        $resumen = $avisos->avisar(
            $fecha === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $fecha),
            $taller,
        );

        if ($taller !== null && $resumen->talleres === 0) {
            $this->components->error('No hay un taller activo con ese uuid.');

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            '%d %s, %d %s de vencimiento, %d de atraso.',
            $resumen->talleres,
            $resumen->talleres === 1 ? 'taller' : 'talleres',
            $resumen->porVencer,
            $resumen->porVencer === 1 ? 'aviso' : 'avisos',
            $resumen->atrasados,
        ));

        if ($resumen->fallidos > 0) {
            $this->components->warn(sprintf('%d %s no se pudo revisar; el error quedó en el registro.', $resumen->fallidos, $resumen->fallidos === 1 ? 'taller' : 'talleres'));
        }

        return self::SUCCESS;
    }
}
