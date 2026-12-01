<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que el asistente de alta («Onboarding») guarda del taller y todavía no
 * tenía dónde: el horario como texto libre, las técnicas elegidas mientras
 * se llena la capacidad, y el nombre, el tamaño y la fecha de envío del
 * documento de verificación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plataforma.talleres', function (Blueprint $table) {
            $table->string('horario_texto', 190)->nullable()->after('whatsapp');
            // Claves de las técnicas marcadas, hasta que «Capacidad» crea sus filas; nulo = todavía no eligió.
            $table->jsonb('onboarding_tecnicas')->nullable()->after('onboarding_paso');
            $table->string('verificacion_documento_nombre', 150)->nullable()->after('verificacion_documento_ruta');
            $table->timestampTz('verificacion_enviada_at')->nullable()->after('verificacion_documento_nombre');
        });
    }

    public function down(): void
    {
        Schema::table('plataforma.talleres', function (Blueprint $table) {
            $table->dropColumn(['horario_texto', 'onboarding_tecnicas', 'verificacion_documento_nombre', 'verificacion_enviada_at']);
        });
    }
};
