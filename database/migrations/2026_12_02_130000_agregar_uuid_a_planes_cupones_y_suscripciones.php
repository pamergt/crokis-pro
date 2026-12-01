<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planes, cupones y suscripciones se identifican en el panel de administración
 * por su uuid, nunca por el id numérico. Las filas que ya existen reciben uno
 * propio (el valor por defecto se evalúa fila por fila).
 */
return new class extends Migration
{
    private const TABLAS = ['plataforma.planes', 'plataforma.cupones', 'plataforma.suscripciones'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropColumn('uuid');
            });
        }
    }
};
