<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * seguridad: acceso. Membresías a talleres, invitaciones y todo lo que
 * respalda el login tokenizado. De cada secreto se guarda solo su hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Una persona puede pertenecer a varios talleres, con un rol en cada uno.
        Schema::create('seguridad.membresias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('rol_id')->constrained('seguridad.roles')->restrictOnDelete();
            $table->string('estado', 15)->default('pendiente');
            // Dueño principal del taller: uno solo, no se le puede cambiar el rol.
            $table->boolean('es_principal')->default(false);
            $table->foreignId('invitado_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampTz('aceptada_at')->nullable();
            $table->timestampTz('desactivada_at')->nullable();
            $table->timestampTz('ultimo_acceso_at')->nullable();
            $table->timestampsTz();

            $table->unique(['usuario_id', 'taller_id']);
            $table->index(['taller_id', 'estado']);
        });
        Esquema::valoresPermitidos('seguridad.membresias', 'estado', ['pendiente', 'activo', 'desactivado']);
        DB::statement('CREATE UNIQUE INDEX seguridad_membresias_un_principal ON seguridad.membresias (taller_id) WHERE es_principal');

        Schema::create('seguridad.invitaciones', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            // Nulo = invitación al equipo interno de Crokis.
            $table->foreignId('taller_id')->nullable()->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('rol_id')->constrained('seguridad.roles')->restrictOnDelete();
            $table->foreignId('invitado_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->unsignedSmallInteger('envios')->default(1);
            $table->timestampTz('ultimo_envio_at');
            $table->timestampTz('expira_at');
            $table->timestampTz('aceptada_at')->nullable();
            $table->timestampTz('revocada_at')->nullable();
            $table->timestampsTz();

            $table->index(['usuario_id', 'taller_id']);
            $table->index('expira_at');
        });

        Schema::create('seguridad.dispositivos_confianza', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('nombre', 120);
            $table->ipAddress('ip')->nullable();
            $table->string('agente_usuario', 500)->nullable();
            $table->timestampTz('ultimo_uso_at');
            $table->timestampTz('expira_at');
            $table->timestampTz('revocado_at')->nullable();
            $table->timestampsTz();

            $table->index(['usuario_id', 'revocado_at']);
        });

        Schema::create('seguridad.tokens_sesion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->foreignId('dispositivo_id')->nullable()->constrained('seguridad.dispositivos_confianza')->nullOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->boolean('recordada')->default(false);
            $table->ipAddress('ip')->nullable();
            $table->string('agente_usuario', 500)->nullable();
            $table->timestampTz('ultimo_uso_at');
            $table->timestampTz('expira_at');
            $table->timestampTz('revocado_at')->nullable();
            $table->string('motivo_revocacion', 40)->nullable();
            $table->timestampsTz();

            $table->index(['usuario_id', 'revocado_at']);
            $table->index('expira_at');
        });

        Schema::create('seguridad.codigos_verificacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->string('proposito', 20)->default('ingreso');
            $table->char('codigo_hash', 64);
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->ipAddress('ip')->nullable();
            $table->timestampTz('expira_at');
            $table->timestampTz('consumido_at')->nullable();
            $table->timestampsTz();

            $table->index(['usuario_id', 'proposito', 'consumido_at']);
        });

        Schema::create('seguridad.intentos_ingreso', function (Blueprint $table) {
            $table->id();
            $table->string('correo', 190);
            $table->foreignId('usuario_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->boolean('exitoso');
            $table->string('motivo', 40)->nullable();
            $table->ipAddress('ip')->nullable();
            $table->string('agente_usuario', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['correo', 'created_at']);
            $table->index(['ip', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguridad.intentos_ingreso');
        Schema::dropIfExists('seguridad.codigos_verificacion');
        Schema::dropIfExists('seguridad.tokens_sesion');
        Schema::dropIfExists('seguridad.dispositivos_confianza');
        Schema::dropIfExists('seguridad.invitaciones');
        Schema::dropIfExists('seguridad.membresias');
    }
};
