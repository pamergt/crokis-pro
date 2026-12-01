<?php

use App\Livewire\Taller\Ayuda;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Ayuda
|--------------------------------------------------------------------------
| Centro de ayuda y «Escribir a soporte». Lo ven y lo usan todos los roles
| del taller (`ayuda.ver`); el panel para escribir queda disponible también
| con un pago pendiente.
*/

Route::get('/ayuda', Ayuda::class)
    ->middleware('can:ayuda.ver')
    ->name('ayuda');
