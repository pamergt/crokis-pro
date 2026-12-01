<?php

use App\Livewire\Taller\Inventario;
use App\Livewire\Taller\InventarioMovimiento;
use App\Livewire\Taller\InventarioNuevo;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inventario del taller
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Ver es `inventario.ver`; agregar insumos y registrar movimientos, `inventario.gestionar`
| (que además se comprueba en cada acción de los componentes). El insumo va por uuid
| en la URL; «nuevo» se declara antes que {insumo}.
*/

Route::get('/inventario', Inventario::class)
    ->middleware('can:inventario.ver')
    ->name('inventario');

Route::get('/inventario/nuevo', InventarioNuevo::class)
    ->middleware('can:inventario.gestionar')
    ->name('inventario.nuevo');

Route::get('/inventario/{insumo}/movimiento', InventarioMovimiento::class)
    ->whereUuid('insumo')
    ->middleware('can:inventario.gestionar')
    ->name('inventario.movimiento');
