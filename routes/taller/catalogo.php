<?php

use App\Livewire\Taller\Catalogo;
use App\Livewire\Taller\CatalogoServicio;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Catálogo del taller
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Ver el catálogo pide `catalogo.ver`; crear, editar y pausar, `catalogo.gestionar`
| (que además se comprueba en cada acción de los componentes).
*/

Route::get('/catalogo', Catalogo::class)
    ->middleware('can:catalogo.ver')
    ->name('catalogo');

// «nuevo» va antes que {servicio}; además {servicio} solo acepta uuid.
Route::get('/catalogo/servicios/nuevo', CatalogoServicio::class)
    ->middleware('can:catalogo.gestionar')
    ->name('catalogo.servicio.nuevo');

Route::get('/catalogo/servicios/{servicio}', CatalogoServicio::class)
    ->whereUuid('servicio')
    ->middleware('can:catalogo.ver')
    ->name('catalogo.servicio');
