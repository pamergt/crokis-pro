<?php

use App\Livewire\Admin\SoporteBandeja;
use App\Livewire\Admin\SoporteTicket;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Soporte (panel de administración)
|--------------------------------------------------------------------------
| La bandeja de tickets de todos los talleres y el detalle de cada uno, por
| su uuid. Ver exige `admin.soporte.ver`; responder, cambiar el estado y
| asignar exigen `admin.soporte.atender` (lo valida cada acción).
*/

Route::get('/soporte', SoporteBandeja::class)
    ->middleware('can:admin.soporte.ver')
    ->name('soporte');

Route::get('/soporte/{ticket}', SoporteTicket::class)
    ->whereUuid('ticket')
    ->middleware('can:admin.soporte.ver')
    ->name('soporte.ticket');
