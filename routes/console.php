<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tareas programadas. En producción hace falta una sola entrada de cron:
|   * * * * * php artisan schedule:run
*/

Schedule::command('crokis:depurar-acceso')->dailyAt('03:10');
Schedule::command('auth:clear-resets')->dailyAt('03:20');

// Cobro de las suscripciones: factura las renovaciones y las pruebas terminadas y avisa de los
// cobros próximos y vencidos. Corre antes que los avisos de pedidos, para que el equipo y los
// talleres lo vean al empezar el día.
Schedule::command('crokis:renovar-suscripciones')
    ->dailyAt('06:30')
    ->timezone('America/Guatemala')
    ->withoutOverlapping(60)
    ->onOneServer();

// Pedidos por vencer y atrasados: cada mañana de Guatemala, antes de que abra el taller.
Schedule::command('crokis:avisar-vencimientos')
    ->dailyAt('07:00')
    ->timezone('America/Guatemala')
    ->withoutOverlapping(60)
    ->onOneServer();

// La bitácora conserva 24 meses (configurable, nunca menos de 12): el primer día de cada mes se depura lo anterior.
Schedule::command('crokis:depurar-bitacora')->monthlyOn(1, '03:40')->timezone('America/Guatemala')->withoutOverlapping(60)->onOneServer();
