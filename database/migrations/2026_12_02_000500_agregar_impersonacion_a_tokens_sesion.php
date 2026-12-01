<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Entrar como este taller»: la sesión de impersonación es un token como
 * cualquier otro (hasheado, con vencimiento y revocable) que además sabe
 * quién del equipo interno hay detrás. Es el servidor quien lo sabe: el
 * navegador no puede declararse impersonador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seguridad.tokens_sesion', function (Blueprint $table) {
            $table->foreignId('impersonador_id')->nullable()->after('dispositivo_id')
                ->constrained('seguridad.usuarios')->nullOnDelete();
            $table->foreignId('impersonacion_taller_id')->nullable()->after('impersonador_id')
                ->constrained('plataforma.talleres')->nullOnDelete();
            $table->string('impersonacion_motivo', 200)->nullable()->after('impersonacion_taller_id');

            $table->index('impersonador_id');
        });
    }

    public function down(): void
    {
        Schema::table('seguridad.tokens_sesion', function (Blueprint $table) {
            $table->dropConstrainedForeignId('impersonacion_taller_id');
            $table->dropConstrainedForeignId('impersonador_id');
            $table->dropColumn('impersonacion_motivo');
        });
    }
};
