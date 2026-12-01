<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada pregunta frecuente lleva una clave estable (como los temas): es lo que
 * la semilla del centro de ayuda usa para no duplicar y lo que la pantalla
 * manda al servidor, en vez del id numérico. Las filas que ya existan reciben
 * una clave propia antes de volverla obligatoria.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('soporte.preguntas_frecuentes', function (Blueprint $table) {
            $table->string('clave', 80)->nullable();
        });

        DB::statement("UPDATE soporte.preguntas_frecuentes SET clave = 'pregunta-' || id WHERE clave IS NULL");
        DB::statement('ALTER TABLE soporte.preguntas_frecuentes ALTER COLUMN clave SET NOT NULL');

        Schema::table('soporte.preguntas_frecuentes', function (Blueprint $table) {
            $table->unique('clave');
        });
    }

    public function down(): void
    {
        Schema::table('soporte.preguntas_frecuentes', function (Blueprint $table) {
            $table->dropUnique(['clave']);
            $table->dropColumn('clave');
        });
    }
};
