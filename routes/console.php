<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tareas programadas. En producción hace falta una sola entrada de cron:
|   * * * * * php artisan schedule:run
*/

Schedule::command('crokis:depurar-acceso')->dailyAt('03:10');
Schedule::command('auth:clear-resets')->dailyAt('03:20');

// Pedidos por vencer y atrasados: cada mañana de Guatemala, antes de que abra el taller.
Schedule::command('crokis:avisar-vencimientos')
    ->dailyAt('07:00')
    ->timezone('America/Guatemala')
    ->withoutOverlapping(60)
    ->onOneServer();
