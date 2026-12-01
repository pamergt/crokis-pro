<?php

use App\Http\Controllers\ModuloPendienteController;
use App\Livewire\Taller\Configuracion;
use App\Livewire\Taller\Inicio;
use App\Livewire\Taller\MiCuenta;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Workspace del taller
|--------------------------------------------------------------------------
| Todas pasan por: auth → tipo:taller → taller.actual (bootstrap/app.php).
| Cada ruta valida además su permiso con `can:`; ocultar el menú no basta.
*/

Route::get('/', Inicio::class)->middleware('can:inicio.ver')->name('inicio');

Route::get('/configuracion/{seccion?}', Configuracion::class)
    ->whereIn('seccion', Configuracion::SECCIONES)
    ->middleware('can:configuracion.ver')
    ->name('configuracion');

Route::get('/mi-cuenta/{seccion?}', MiCuenta::class)
    ->whereIn('seccion', MiCuenta::SECCIONES)
    ->name('cuenta');

// Módulos que llegan en las siguientes fases: mismo shell, estado «en construcción».
Route::get('/modulo/{modulo}', [ModuloPendienteController::class, 'taller'])->name('modulo');
