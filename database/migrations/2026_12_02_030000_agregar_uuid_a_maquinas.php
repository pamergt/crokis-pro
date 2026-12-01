<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las URL de una máquina llevan su uuid, nunca el id numérico. Las filas que
 * ya existen reciben uno propio (el valor por defecto se evalúa fila por fila).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produccion.maquinas', function (Blueprint $table) {
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
        });
    }

    public function down(): void
    {
        Schema::table('produccion.maquinas', function (Blueprint $table) {
            $table->dropColumn('uuid');
        });
    }
};
