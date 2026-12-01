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

Route::get('/', Inicio::class)->middleware(['alta.pendiente', 'can:inicio.ver'])->name('inicio');

Route::get('/configuracion/{seccion?}', Configuracion::class)
    ->whereIn('seccion', Configuracion::SECCIONES)
    ->middleware('can:configuracion.ver')
    ->name('configuracion');

Route::get('/mi-cuenta/{seccion?}', MiCuenta::class)
    ->whereIn('seccion', MiCuenta::SECCIONES)
    ->name('cuenta');

// Cada módulo registra sus rutas en routes/taller/<modulo>.php (se cargan solas).
// Nombres fijados por config/navegacion.php: taller.pedidos, taller.catalogo,
// taller.maquinas, taller.clientes, taller.produccion, taller.inventario,
// taller.finanzas, taller.reportes y taller.ayuda.
foreach (glob(__DIR__.'/taller/*.php') ?: [] as $archivo) {
    require $archivo;
}

// Módulos que todavía no tienen pantalla: mismo shell, estado «en construcción».
Route::get('/modulo/{modulo}', [ModuloPendienteController::class, 'taller'])->name('modulo');
