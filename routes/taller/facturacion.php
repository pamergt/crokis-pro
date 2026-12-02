<?php

use App\Http\Controllers\Taller\FacturaController;
use App\Http\Controllers\Taller\PagoVencidoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Facturación del taller: facturas imprimibles y pago vencido
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| La factura es una página HTML lista para imprimir o guardar como PDF: la ve quien
| puede ver la facturación y solo si es de su taller. «Seguir consultando» (pago
| vencido) es de quien lo puede regularizar. Ninguna se bloquea en solo lectura:
| las habilidades de facturación quedan libres para poder regularizar el pago.
*/

Route::get('/configuracion/plan/facturas/{uuid}', FacturaController::class)
    ->middleware('can:facturacion.ver')
    ->name('facturas.mostrar');

Route::post('/pago-vencido/posponer', [PagoVencidoController::class, 'posponer'])
    ->middleware('can:facturacion.gestionar')
    ->name('pago_vencido.posponer');
