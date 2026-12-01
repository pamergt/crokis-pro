<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * auditoria.registros: índice por evento y fecha, para los filtros por tipo de
 * Configuración → Auditoría y para contar los registros por evento sin recorrer la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX auditoria_registros_evento_created_at_index ON auditoria.registros (evento, created_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS auditoria.auditoria_registros_evento_created_at_index');
    }
};
