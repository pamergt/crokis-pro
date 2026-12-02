<?php

namespace App\Http\Controllers\Taller;

use App\Http\Controllers\Controller;
use App\Http\Middleware\MostrarPagoVencido;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Http\RedirectResponse;

/**
 * «Seguir consultando» de la pantalla de pago vencido: pospone el aviso durante
 * la sesión y vuelve al Inicio.
 */
final class PagoVencidoController extends Controller
{
    public function posponer(ContextoTaller $contexto): RedirectResponse
    {
        MostrarPagoVencido::posponer($contexto->taller() ?? abort(403));

        return redirect()->route('taller.inicio');
    }
}
