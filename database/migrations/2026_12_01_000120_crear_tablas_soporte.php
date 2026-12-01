<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * soporte: centro de ayuda (contenido global) y tickets que los talleres
 * le escriben al equipo de Crokis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('soporte.temas_ayuda', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30)->unique();
            $table->string('nombre', 80);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestampsTz();
        });

        Schema::create('soporte.preguntas_frecuentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tema_id')->constrained('soporte.temas_ayuda')->cascadeOnDelete();
            $table->string('pregunta', 255);
            $table->text('respuesta');
            $table->jsonb('pasos')->default('[]');
            $table->string('enlace_modulo', 30)->nullable();
            $table->string('enlace_etiqueta', 80)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->timestampsTz();
        });

        Schema::create('soporte.votos_pregunta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pregunta_id')->constrained('soporte.preguntas_frecuentes')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->boolean('util');
            $table->timestampsTz();

            $table->unique(['pregunta_id', 'usuario_id']);
        });

        DB::statement('CREATE SEQUENCE IF NOT EXISTS soporte.tickets_numero_seq START WITH 1001');

        Schema::create('soporte.tickets', function (Blueprint $table) {
            $table->id();
            // Número visible (#482), correlativo global.
            $table->unsignedInteger('numero')->default(DB::raw("nextval('soporte.tickets_numero_seq')"))->unique();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->string('asunto', 200);
            $table->string('tema', 15)->default('otro');
            $table->string('pantalla_origen', 60)->nullable();
            $table->string('estado', 12)->default('abierto');
            $table->string('prioridad', 6)->default('media');
            $table->string('canal', 6)->default('hilo');
            $table->foreignId('asignado_a_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampTz('primera_respuesta_at')->nullable();
            $table->timestampTz('resuelto_at')->nullable();
            $table->timestampsTz();

            $table->index(['estado', 'created_at']);
            $table->index(['taller_id', 'created_at']);
            $table->index(['asignado_a_id', 'estado']);
        });
        Esquema::valoresPermitidos('soporte.tickets', 'tema', ['pedidos', 'catalogo', 'produccion', 'cobros', 'otro']);
        Esquema::valoresPermitidos('soporte.tickets', 'estado', ['abierto', 'en_progreso', 'resuelto']);
        Esquema::valoresPermitidos('soporte.tickets', 'prioridad', ['alta', 'media', 'baja']);
        Esquema::valoresPermitidos('soporte.tickets', 'canal', ['hilo', 'correo']);
        DB::statement('ALTER SEQUENCE soporte.tickets_numero_seq OWNED BY soporte.tickets.numero');

        Schema::create('soporte.mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained('soporte.tickets')->cascadeOnDelete();
            $table->string('origen', 6);
            $table->foreignId('autor_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->text('texto');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['ticket_id', 'created_at']);
        });
        Esquema::valoresPermitidos('soporte.mensajes', 'origen', ['taller', 'crokis']);
    }

    public function down(): void
    {
        Schema::dropIfExists('soporte.mensajes');
        Schema::dropIfExists('soporte.tickets');
        DB::statement('DROP SEQUENCE IF EXISTS soporte.tickets_numero_seq');
        Schema::dropIfExists('soporte.votos_pregunta');
        Schema::dropIfExists('soporte.preguntas_frecuentes');
        Schema::dropIfExists('soporte.temas_ayuda');
    }
};
