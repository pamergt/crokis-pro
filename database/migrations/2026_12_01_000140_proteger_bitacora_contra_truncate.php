<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La bitácora ya rechaza UPDATE y DELETE fila por fila; TRUNCATE no dispara
 * esos triggers, así que lleva el suyo.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE TRIGGER auditoria_registros_sin_truncate BEFORE TRUNCATE ON auditoria.registros '
            .'FOR EACH STATEMENT EXECUTE FUNCTION auditoria.impedir_modificacion()'
        );
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS auditoria_registros_sin_truncate ON auditoria.registros');
    }
};
