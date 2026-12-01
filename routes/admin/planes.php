<?php

use App\Livewire\Admin\Planes;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Planes, cupones y suscripciones
|--------------------------------------------------------------------------
| Ver es `admin.planes.ver` (solo Super-admin); todo lo que cambia algo
| (planes, cupones, suscripciones, oferta) es `admin.planes.gestionar`, que
| piden los componentes en cada acción. La pestaña sale de la URL.
*/

Route::get('/planes/{pestana?}', Planes::class)
    ->whereIn('pestana', Planes::PESTANAS)
    ->middleware('can:admin.planes.ver')
    ->name('planes');
