<?php

use App\Livewire\Taller\Pedidos\EntregasSolo;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Entregas
|--------------------------------------------------------------------------
| La pestaña Entregas de Pedidos es el componente `taller.pedidos.entregas`,
| que monta la página de Pedidos. Esta ruta lo muestra solo, sin las pestañas,
| y se registra antes que `/pedidos/{vista?}` para que no la tome esa.
*/

Route::get('/pedidos/entregas-solo', EntregasSolo::class)
    ->middleware('can:pedidos.ver')
    ->name('pedidos.entregas.solo');
