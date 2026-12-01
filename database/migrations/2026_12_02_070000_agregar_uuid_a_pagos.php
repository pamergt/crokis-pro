<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Anular un pago se pide por su uuid, nunca por el id numérico. Los pagos
 * que ya existen reciben uno propio (el valor por defecto se evalúa fila por fila).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finanzas.pagos', function (Blueprint $table) {
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
        });
    }

    public function down(): void
    {
        Schema::table('finanzas.pagos', function (Blueprint $table) {
            $table->dropColumn('uuid');
        });
    }
};
