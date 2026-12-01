<?php

use App\Livewire\Admin\Configuracion;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Configuración del panel de administración
|--------------------------------------------------------------------------
| /admin/configuracion/{seccion?}: general (la de entrada), correos,
| transportistas, flags y auditoria. Ver exige `admin.configuracion.ver`
| (solo el Super-admin); la sección Auditoría, además, `admin.auditoria.ver`.
| Cada sección vuelve a comprobar su permiso, y cada acción el suyo.
*/

Route::get('/configuracion/{seccion?}', Configuracion::class)
    ->whereIn('seccion', Configuracion::SECCIONES)
    ->middleware('can:admin.configuracion.ver')
    ->name('configuracion');
