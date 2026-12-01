<?php

use App\Livewire\Admin\Talleres;
use App\Livewire\Admin\TalleresCrear;
use App\Livewire\Admin\TalleresDetalle;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Talleres (panel de administración)
|--------------------------------------------------------------------------
| Se carga dentro del grupo del panel (auth → tipo:interno → ambito.plataforma).
| Ver la lista, la capacidad y el detalle pide `admin.talleres.ver`; crear un
| taller pide `admin.talleres.gestionar`, y cada acción de los componentes
| vuelve a comprobar el permiso que le toca. El orden importa: «crear» y las
| vistas de la lista van antes que el uuid de un taller.
*/

Route::get('/talleres/crear', TalleresCrear::class)
    ->middleware('can:admin.talleres.gestionar')
    ->name('talleres.crear');

Route::get('/talleres/{vista?}', Talleres::class)
    ->whereIn('vista', Talleres::VISTAS)
    ->middleware('can:admin.talleres.ver')
    ->name('talleres');

Route::get('/talleres/{taller}', TalleresDetalle::class)
    ->whereUuid('taller')
    ->middleware('can:admin.talleres.ver')
    ->name('talleres.detalle');
