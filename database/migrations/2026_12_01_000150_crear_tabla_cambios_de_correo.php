<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El correo es la llave de acceso: no cambia hasta que la persona confirma,
 * desde el buzón nuevo, un enlace de un solo uso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seguridad.cambios_correo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->string('correo_nuevo', 190);
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expira_at');
            $table->timestampTz('confirmado_at')->nullable();
            $table->timestampsTz();

            $table->index(['usuario_id', 'confirmado_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguridad.cambios_correo');
    }
};
