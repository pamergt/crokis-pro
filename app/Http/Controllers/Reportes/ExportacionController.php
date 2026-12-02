<?php

namespace App\Http\Controllers\Reportes;

use App\Enums\RangoDeReporte;
use App\Http\Controllers\Controller;
use App\Services\Acceso\GestorSesiones;
use App\Services\Auditoria\Bitacora;
use App\Services\Reportes\AccesoAReportes;
use App\Services\Reportes\ExportacionDePedidos;
use App\Services\Reportes\ReporteDelTaller;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Exportar» de Reportes: baja como CSV los pedidos completados del rango
 * que se está mirando (UTF-8 con BOM, separador coma). El monto sale solo
 * para quien ve precios, y con él el IVA si algún pedido del periodo lo trae.
 */
final class ExportacionController extends Controller
{
    public function __invoke(
        Request $request,
        ContextoTaller $contexto,
        AccesoAReportes $acceso,
        ReporteDelTaller $reportes,
        ExportacionDePedidos $exportacion,
        Bitacora $bitacora,
        GestorSesiones $sesiones,
    ): StreamedResponse {
        // Dentro de un taller como soporte de Crokis no se extraen datos en masa.
        abort_if($sesiones->impersonadorDe($request) !== null, 403);

        $taller = $contexto->taller() ?? abort(403);

        // El plan sin reportes tampoco exporta.
        abort_unless($acceso->incluidoEnElPlan($taller), 403);

        $rango = RangoDeReporte::desde($request->query('rango'));
        $periodo = $rango->periodo($reportes->hoy($taller));
        $conMontos = Gate::allows('pedidos.ver_precios');
        $conIva = $conMontos && $exportacion->conIva($taller, $periodo);
        $archivo = $exportacion->nombreDeArchivo($rango->value, $periodo);

        $bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'reportes.exportado',
            'Exportó los pedidos completados de '.$rango->etiqueta(),
            $periodo->texto(),
            datos: ['rango' => $rango->value, 'archivo' => $archivo],
        );

        return response()->streamDownload(function () use ($taller, $periodo, $conMontos, $conIva, $exportacion): void {
            $salida = fopen('php://output', 'w');

            // BOM: Excel abre el archivo como UTF-8 y respeta tildes y eñes.
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $exportacion->cabecera($conMontos, $conIva), ',', '"', '', "\r\n");

            foreach ($exportacion->filas($taller, $periodo, $conMontos, $conIva) as $fila) {
                fputcsv($salida, $fila, ',', '"', '', "\r\n");
            }

            fclose($salida);
        }, $archivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
