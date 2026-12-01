<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * comunicacion.envios_correo: marca los correos de prueba («Enviar prueba» de
 * Configuración → Correos). Quedan en el registro, pero no cuentan en los
 * «envíos este mes» de cada plantilla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comunicacion.envios_correo', function (Blueprint $table) {
            $table->boolean('es_prueba')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('comunicacion.envios_correo', function (Blueprint $table) {
            $table->dropColumn('es_prueba');
        });
    }
};
