<?php

use App\Http\Controllers\Acceso\ConfirmacionDeCorreoController;
use App\Http\Controllers\Acceso\ImpersonacionController;
use App\Http\Controllers\Acceso\IngresoController;
use App\Http\Controllers\Acceso\InvitacionController;
use App\Http\Controllers\Acceso\RecuperacionController;
use App\Http\Controllers\Acceso\SeleccionTallerController;
use App\Http\Controllers\Acceso\VerificacionController;
use App\Http\Controllers\LegalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Acceso
|--------------------------------------------------------------------------
| Login, verificación en dos pasos, recuperación de contraseña y activación
| por invitación. No hay registro abierto: las cuentas las crea el equipo
| de Crokis o el dueño de un taller.
|
| El workspace vive en routes/taller.php y el panel interno en
| routes/admin.php (ver bootstrap/app.php).
*/

Route::middleware('guest')->group(function (): void {
    Route::get('/ingresar', [IngresoController::class, 'mostrar'])->name('acceso.ingresar');
    Route::post('/ingresar', [IngresoController::class, 'ingresar'])->middleware('throttle:acceso');

    Route::get('/verificar', [VerificacionController::class, 'mostrar'])->name('acceso.verificar');
    Route::post('/verificar', [VerificacionController::class, 'verificar'])->middleware('throttle:acceso');
    Route::post('/verificar/reenviar', [VerificacionController::class, 'reenviar'])
        ->middleware('throttle:acceso-correo')
        ->name('acceso.verificar.reenviar');

    Route::get('/recuperar', [RecuperacionController::class, 'solicitar'])->name('acceso.recuperar');
    Route::post('/recuperar', [RecuperacionController::class, 'enviar'])->middleware('throttle:acceso-correo');
    Route::get('/recuperar/enviado', [RecuperacionController::class, 'enviado'])->name('acceso.recuperar.enviado');
    Route::get('/restablecer/{token}', [RecuperacionController::class, 'definir'])->name('acceso.restablecer');
    Route::post('/restablecer', [RecuperacionController::class, 'guardar'])
        ->middleware('throttle:acceso')
        ->name('acceso.restablecer.guardar');
    Route::get('/restablecer-listo', [RecuperacionController::class, 'listo'])->name('acceso.restablecer.listo');
});

// La invitación funciona aunque haya otra sesión abierta en el navegador.
Route::get('/invitacion/{token}', [InvitacionController::class, 'mostrar'])->name('acceso.invitacion');
Route::post('/invitacion/{token}', [InvitacionController::class, 'aceptar'])->middleware('throttle:acceso');

// Confirmación de un correo nuevo: el enlace llega al buzón que se quiere usar.
Route::get('/correo/confirmar/{token}', ConfirmacionDeCorreoController::class)
    ->middleware('throttle:acceso')
    ->name('acceso.correo.confirmar');

Route::get('/legal/{documento?}', LegalController::class)
    ->whereIn('documento', ['terminos', 'privacidad'])
    ->name('legal');

Route::middleware('auth')->group(function (): void {
    Route::post('/salir', [IngresoController::class, 'salir'])->name('acceso.salir');

    // Salida de «Entrar como este taller»: la sesión del taller vuelve al panel.
    Route::post('/impersonacion/terminar', [ImpersonacionController::class, 'terminar'])->name('acceso.impersonacion.terminar');

    Route::middleware('tipo:taller')->group(function (): void {
        Route::get('/talleres', [SeleccionTallerController::class, 'mostrar'])->name('acceso.talleres');
        Route::post('/talleres', [SeleccionTallerController::class, 'elegir']);
    });
});

// Las URL que no existen también pasan por el grupo `web`: la página 404
// sale con sesión, cabeceras de seguridad y el diseño de «Estados y errores».
Route::fallback(fn () => abort(404));
