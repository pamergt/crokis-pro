<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * logistica.envios: cuándo se cerró el envío («Entregado» o «Devuelto o
 * rechazado»). `entregado_at` solo marca la entrega; con `cerrado_at` el
 * tablero sabe qué cerró esta semana sin recorrer el historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logistica.envios', function (Blueprint $table) {
            $table->timestampTz('cerrado_at')->nullable()->after('entregado_at');

            $table->index(['taller_id', 'cerrado_at']);
        });
    }

    public function down(): void
    {
        Schema::table('logistica.envios', function (Blueprint $table) {
            $table->dropIndex(['taller_id', 'cerrado_at']);
            $table->dropColumn('cerrado_at');
        });
    }
};
