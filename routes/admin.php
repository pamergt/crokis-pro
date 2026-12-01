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

// Cada módulo registra sus rutas en routes/admin/<modulo>.php (se cargan solas).
// Nombres fijados por config/navegacion.php: admin.talleres, admin.soporte,
// admin.planes y admin.configuracion.
foreach (glob(__DIR__.'/admin/*.php') ?: [] as $archivo) {
    require $archivo;
}

// Módulos que todavía no tienen pantalla: mismo shell, estado «en construcción».
Route::get('/modulo/{modulo}', [ModuloPendienteController::class, 'admin'])->name('modulo');
