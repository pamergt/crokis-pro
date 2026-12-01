<?php

use App\Livewire\Taller\Clientes;
use App\Livewire\Taller\Clientes\Detalle;
use App\Livewire\Taller\Clientes\Nuevo;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Clientes del taller
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Ver pide `clientes.ver`; agregar, editar, anotar y fijar precios, `clientes.gestionar`
| (que además se comprueba en cada acción de los componentes). El cliente va por
| uuid en la URL; «nuevo» se declara antes que {cliente}.
*/

Route::get('/clientes', Clientes::class)
    ->middleware('can:clientes.ver')
    ->name('clientes');

Route::get('/clientes/nuevo', Nuevo::class)
    ->middleware('can:clientes.gestionar')
    ->name('clientes.nuevo');

Route::get('/clientes/{cliente}', Detalle::class)
    ->whereUuid('cliente')
    ->middleware('can:clientes.ver')
    ->name('clientes.detalle');
