<?php

namespace App\Console\Commands;

use App\Services\Plataforma\Planes\RenovacionDeSuscripciones;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * El ciclo de cobro de las suscripciones: genera la factura de las que llegan a
 * su día de cobro, cierra las pruebas terminadas y avisa de lo que se acerca o
 * se venció. Corre cada mañana (routes/console.php); las reglas están en
 * {@see RenovacionDeSuscripciones}. Se puede repetir sin facturar ni avisar dos veces.
 */
class RenovarSuscripciones extends Command
{
    protected $signature = 'crokis:renovar-suscripciones
        {--fecha= : Día a procesar, AAAA-MM-DD (para pruebas y reprocesos; sin él, hoy en cada taller)}
        {--taller= : uuid de un solo taller (sin él, todos los activos)}';

    protected $description = 'Factura las renovaciones y las pruebas terminadas, y avisa de los cobros próximos y vencidos';

    public function handle(RenovacionDeSuscripciones $renovacion): int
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

        $resumen = $renovacion->renovar(
            $fecha === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $fecha),
            $taller,
        );

        if ($taller !== null && $resumen->talleres === 0) {
            $this->components->error('No hay un taller activo con una suscripción de pago con ese uuid.');

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            '%d %s: %d %s (%d por fin de prueba), %d sin costo, %d %s previos y %d %s de mora.',
            $resumen->talleres,
            $resumen->talleres === 1 ? 'taller' : 'talleres',
            $resumen->facturas,
            $resumen->facturas === 1 ? 'factura nueva' : 'facturas nuevas',
            $resumen->pruebasTerminadas,
            $resumen->sinCobro,
            $resumen->avisosPrevios,
            $resumen->avisosPrevios === 1 ? 'aviso' : 'avisos',
            $resumen->avisosDeMora,
            $resumen->avisosDeMora === 1 ? 'aviso' : 'avisos',
        ));

        if ($resumen->omitidas > 0) {
            $this->components->warn(sprintf('%d %s sin precio en su ciclo: no se facturó, revisá el plan.', $resumen->omitidas, $resumen->omitidas === 1 ? 'suscripción' : 'suscripciones'));
        }

        if ($resumen->fallidos > 0) {
            $this->components->warn(sprintf('%d %s no se pudo revisar; el error quedó en el registro.', $resumen->fallidos, $resumen->fallidos === 1 ? 'taller' : 'talleres'));
        }

        return self::SUCCESS;
    }
}
