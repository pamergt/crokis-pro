<?php

namespace App\Http\Controllers\Taller;

use App\Http\Controllers\Controller;
use App\Models\Plataforma\Factura;
use App\Services\Plataforma\Planes\DocumentoDeFactura;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/**
 * La factura de la suscripción del taller como página para imprimir o guardar
 * como PDF. Solo las del taller de la sesión: la de otro taller es un 404.
 */
final class FacturaController extends Controller
{
    public function __invoke(string $uuid, ContextoTaller $contexto, DocumentoDeFactura $documento): View
    {
        abort_unless(Str::isUuid($uuid), 404);

        $taller = $contexto->taller() ?? abort(403);
        $factura = Factura::query()->where('taller_id', $taller->getKey())->where('uuid', $uuid)->firstOrFail();

        return view('facturas.documento', ['factura' => $documento->de($factura, $taller)]);
    }
}
