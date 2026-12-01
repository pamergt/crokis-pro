<?php

use App\Livewire\Taller\Maquinas;
use App\Livewire\Taller\Maquinas\Editor;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Máquinas y capacidad
|--------------------------------------------------------------------------
| Ver es `maquinas.ver`; todo lo que cambia algo (agregar, editar, estado,
| capacidad) es `maquinas.gestionar`. Las máquinas van por uuid en la URL.
*/

Route::get('/maquinas/equipo/nueva', Editor::class)
    ->middleware('can:maquinas.gestionar')
    ->name('maquinas.nueva');

Route::get('/maquinas/equipo/{maquina}', Editor::class)
    ->whereUuid('maquina')
    ->middleware('can:maquinas.gestionar')
    ->name('maquinas.editar');

Route::get('/maquinas/{vista?}', Maquinas::class)
    ->whereIn('vista', Maquinas::VISTAS)
    ->middleware('can:maquinas.ver')
    ->name('maquinas');
