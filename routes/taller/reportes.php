<?php

use App\Http\Controllers\Reportes\ExportacionController;
use App\Livewire\Taller\Reportes;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Reportes
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Ver y exportar piden `reportes.ver` (Dueño y Gerente); además el plan del
| taller tiene que incluir reportes: la pantalla invita a mejorar de plan y la
| exportación responde 403. El rango va en la URL (`?rango=`).
*/

Route::get('/reportes', Reportes::class)
    ->middleware('can:reportes.ver')
    ->name('reportes');

Route::get('/reportes/exportar', ExportacionController::class)
    ->middleware('can:reportes.ver')
    ->name('reportes.exportar');
