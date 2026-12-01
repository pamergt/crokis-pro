<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * auditoria: bitácora de acciones sensibles. Es de solo inserción: la base
 * rechaza cualquier UPDATE o DELETE sobre sus filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria.registros', function (Blueprint $table) {
            $table->id();
            // Nulo = acción de plataforma que no pertenece a un taller.
            $table->foreignId('taller_id')->nullable()->index();
            $table->foreignId('usuario_id')->nullable()->index();
            // Copia del nombre: el registro debe seguir legible si la cuenta se elimina.
            $table->string('actor_nombre', 120)->nullable();
            $table->string('categoria', 20);
            $table->string('evento', 60);
            $table->string('descripcion', 255);
            $table->string('detalle', 500)->nullable();
            $table->string('sujeto_tipo', 80)->nullable();
            $table->unsignedBigInteger('sujeto_id')->nullable();
            $table->jsonb('datos')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->string('agente_usuario', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['categoria', 'created_at']);
            $table->index(['sujeto_tipo', 'sujeto_id']);
            $table->index('created_at');
        });

        Esquema::soloInsercion('auditoria.registros');
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria.registros');
        DB::statement('DROP FUNCTION IF EXISTS auditoria.impedir_modificacion()');
    }
};
