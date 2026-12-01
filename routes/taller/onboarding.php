<?php

use App\Livewire\Taller\Onboarding;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Asistente de alta del taller («Onboarding»)
|--------------------------------------------------------------------------
| Lo usa el dueño del taller recién activado: pantalla completa, fuera del
| shell del workspace. Sin paso es la bienvenida; el resto de los pasos van
| por nombre. Entrar pide `usuarios.gestionar` (solo el dueño lo tiene entre
| los roles de taller) y `taller.editar`; cada paso lo vuelve a comprobar.
*/

Route::get('/bienvenida/{paso?}', Onboarding::class)
    ->whereIn('paso', AsistenteDeAlta::PASOS)
    ->middleware(['can:usuarios.gestionar', 'can:taller.editar'])
    ->name('onboarding');
