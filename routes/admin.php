<?php

use App\Http\Controllers\ModuloPendienteController;
use App\Livewire\Admin\UsuariosInternos;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Panel de administración de Crokis
|--------------------------------------------------------------------------
| Todas pasan por: auth → tipo:interno → ambito.plataforma (bootstrap/app.php).
*/

Route::get('/', [ModuloPendienteController::class, 'inicioAdmin'])
    ->middleware('can:admin.inicio.ver')
    ->name('inicio');

Route::get('/usuarios-internos', UsuariosInternos::class)
    ->middleware('can:admin.internos.ver')
    ->name('internos');

Route::get('/modulo/{modulo}', [ModuloPendienteController::class, 'admin'])->name('modulo');
