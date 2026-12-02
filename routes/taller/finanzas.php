<?php

use App\Livewire\Taller\Finanzas;
use App\Livewire\Taller\FinanzasGastos;
use App\Models\Finanzas\Pago;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Finanzas
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Entrar a los cobros pide ver los de todo el taller o los de los pedidos
| propios (PagoPolicy::viewAny). Los gastos son del taller entero: pide
| `finanzas.ver`, así que Ventas no entra. Registrar y anular pagos o
| gastos piden `finanzas.gestionar`, que cada acción de los componentes
| vuelve a comprobar.
*/

Route::get('/finanzas', Finanzas::class)
    ->middleware('can:viewAny,'.Pago::class)
    ->name('finanzas');

Route::get('/finanzas/gastos', FinanzasGastos::class)
    ->middleware('can:finanzas.ver')
    ->name('finanzas.gastos');
