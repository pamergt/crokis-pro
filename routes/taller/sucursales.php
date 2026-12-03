<?php

use App\Livewire\Taller\Sucursales;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sucursales
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| No pide un permiso: la pantalla es de quien tiene dos o más sucursales sin
| pausar, cualquiera sea su rol, y con una sola responde 404 (la regla vive en
| `SucursalesDeLaPersona` y el componente la vuelve a validar en cada petición).
| Lo que se ve de cada sucursal lo decide el rol que la persona tiene en ella.
| El rango va en la URL (`?rango=`), como en Reportes.
*/

Route::get('/sucursales', Sucursales::class)->name('sucursales');
