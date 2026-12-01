<?php

use App\Livewire\Taller\Finanzas;
use App\Models\Finanzas\Pago;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Finanzas
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Entrar pide ver los cobros de todo el taller o los de los pedidos propios
| (PagoPolicy::viewAny); registrar y anular pagos piden `finanzas.gestionar`,
| que cada acción de los componentes vuelve a comprobar.
*/

Route::get('/finanzas', Finanzas::class)
    ->middleware('can:viewAny,'.Pago::class)
    ->name('finanzas');
