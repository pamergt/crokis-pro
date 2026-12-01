<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tareas programadas. En producción hace falta una sola entrada de cron:
|   * * * * * php artisan schedule:run
*/

Schedule::command('crokis:depurar-acceso')->dailyAt('03:10');
Schedule::command('auth:clear-resets')->dailyAt('03:20');
