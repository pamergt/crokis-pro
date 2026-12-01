<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Producción mueve los trabajos desde el navegador: cada uno se identifica
 * por su uuid, nunca por el id numérico. Las filas que ya existen reciben uno
 * propio (el valor por defecto se evalúa fila por fila). También se indexa el
 * pedido, que la tabla usa en cada consulta de Producción y no tenía índice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produccion.programaciones', function (Blueprint $table) {
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            $table->index('pedido_id', 'produccion_programaciones_pedido_idx');
        });
    }

    public function down(): void
    {
        Schema::table('produccion.programaciones', function (Blueprint $table) {
            $table->dropIndex('produccion_programaciones_pedido_idx');
            $table->dropColumn('uuid');
        });
    }
};
