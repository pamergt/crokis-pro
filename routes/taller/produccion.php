<?php

use App\Livewire\Taller\Produccion;
use App\Models\Produccion\Programacion;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Producción
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Entrar pide ver la agenda de todo el taller o avanzar las tareas propias
| (ProgramacionPolicy::viewAny). El Operario solo ve el calendario con sus
| tareas: la vista por máquina y la carga piden `produccion.ver`, y cada
| acción de la pantalla vuelve a comprobar su propio permiso.
*/

Route::get('/produccion/{vista?}', Produccion::class)
    ->whereIn('vista', Produccion::VISTAS)
    ->middleware('can:viewAny,'.Programacion::class)
    ->name('produccion');
