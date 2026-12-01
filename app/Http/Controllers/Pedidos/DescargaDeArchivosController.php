<?php

namespace App\Http\Controllers\Pedidos;

use App\Http\Controllers\Controller;
use App\Models\Ventas\ArchivoArte;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Services\Pedidos\ArteDelPedido;
use App\Services\Pedidos\MockupsDelPedido;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Los archivos de un pedido viven en el disco privado: la única forma de
 * llegar a ellos es esta, que antes comprueba que la persona puede ver el
 * pedido (el del taller actual y, si es Operario, uno que tiene asignado).
 */
class DescargaDeArchivosController extends Controller
{
    /**
     * El arte siempre se baja como adjunto: nunca se abre dentro de la página.
     */
    public function arte(Request $request, string $pedido, string $archivo): StreamedResponse
    {
        $pedido = $this->pedido($request, $pedido);

        $registro = ArchivoArte::query()
            ->whereIn('pedido_item_id', $pedido->items()->select('id'))
            ->where('uuid', $archivo)
            ->firstOrFail();

        abort_unless(Storage::disk(ArteDelPedido::DISCO)->exists($registro->ruta), 404);

        return Storage::disk(ArteDelPedido::DISCO)->download($registro->ruta, $registro->nombre, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * La imagen de una versión del mockup, para mostrarla en el detalle: solo
     * PNG, JPG o WebP (lo valida la subida), nunca algo que ejecute código.
     */
    public function mockup(Request $request, string $pedido, int $version): StreamedResponse
    {
        $pedido = $this->pedido($request, $pedido);

        $mockup = Mockup::query()->where('pedido_id', $pedido->getKey())->where('version', $version)->firstOrFail();

        abort_unless($mockup->archivo_ruta !== null && Storage::disk(MockupsDelPedido::DISCO)->exists($mockup->archivo_ruta), 404);

        return Storage::disk(MockupsDelPedido::DISCO)->response($mockup->archivo_ruta, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function pedido(Request $request, string $uuid): Pedido
    {
        return Pedido::query()->visiblesPara($request->user())->where('uuid', $uuid)->firstOrFail();
    }
}
