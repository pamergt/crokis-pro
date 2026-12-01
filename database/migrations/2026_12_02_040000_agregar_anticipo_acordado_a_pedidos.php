<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anticipo que se acordó con el cliente al crear el pedido, tal como se
 * escribió («50%», «Q 1,000»): texto libre, no un cálculo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas.pedidos', function (Blueprint $table) {
            $table->string('anticipo_acordado', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ventas.pedidos', function (Blueprint $table) {
            $table->dropColumn('anticipo_acordado');
        });
    }
};
