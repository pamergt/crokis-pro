<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * comunicacion: lo que el sistema le avisa a la gente. Notificaciones de la
 * campana, preferencias de aviso, plantillas de correo y textos del taller.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comunicacion.notificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            // Nulo = aviso de la cuenta o del panel admin, no de un taller.
            $table->foreignId('taller_id')->nullable()->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->string('tipo', 50);
            $table->string('tono', 10)->default('info');
            $table->string('titulo', 255);
            $table->string('url', 255)->nullable();
            $table->jsonb('datos')->nullable();
            $table->timestampTz('leida_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['usuario_id', 'taller_id', 'leida_at']);
            $table->index(['usuario_id', 'created_at']);
        });
        Esquema::valoresPermitidos('comunicacion.notificaciones', 'tono', ['info', 'exito', 'aviso', 'alerta']);

        // Qué avisos quiere cada persona y por dónde. Sin fila = valor por defecto del aviso.
        Schema::create('comunicacion.preferencias_notificacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->string('aviso', 40);
            $table->boolean('en_app')->default(true);
            $table->boolean('por_correo')->default(false);
            $table->timestampsTz();

            $table->unique(['usuario_id', 'aviso']);
        });

        // Correos transaccionales que administra el equipo de Crokis.
        Schema::create('comunicacion.plantillas_correo', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 120);
            $table->string('asunto', 200);
            $table->text('cuerpo');
            $table->jsonb('variables')->default('[]');
            // Crítico = no se puede apagar (activación, recuperar contraseña, invitación).
            $table->boolean('critico')->default(false);
            $table->boolean('activo')->default(true);
            $table->string('nota', 255)->nullable();
            $table->timestampsTz();
        });
        Esquema::restriccion('comunicacion.plantillas_correo', 'comunicacion_plantillas_correo_critico_activo', 'NOT critico OR activo');

        Schema::create('comunicacion.envios_correo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plantilla_id')->nullable()->constrained('comunicacion.plantillas_correo')->nullOnDelete();
            $table->string('clave', 40);
            $table->foreignId('taller_id')->nullable()->constrained('plataforma.talleres')->nullOnDelete();
            $table->string('destinatario', 190);
            $table->string('estado', 10)->default('enviado');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['clave', 'created_at']);
        });
        Esquema::valoresPermitidos('comunicacion.envios_correo', 'estado', ['enviado', 'fallido']);

        // Textos que el taller le manda a sus clientes (WhatsApp), con variables.
        Schema::create('comunicacion.plantillas_mensaje', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->string('clave', 40);
            $table->string('etiqueta', 80);
            $table->text('texto');
            $table->timestampsTz();

            $table->unique(['taller_id', 'clave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comunicacion.plantillas_mensaje');
        Schema::dropIfExists('comunicacion.envios_correo');
        Schema::dropIfExists('comunicacion.plantillas_correo');
        Schema::dropIfExists('comunicacion.preferencias_notificacion');
        Schema::dropIfExists('comunicacion.notificaciones');
    }
};
