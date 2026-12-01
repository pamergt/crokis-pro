<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * seguridad: identidad. Roles, permisos y usuarios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seguridad.roles', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 60);
            $table->string('ambito', 10);
            $table->string('descripcion', 255);
            $table->string('limite', 255)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestampsTz();
        });
        Esquema::valoresPermitidos('seguridad.roles', 'ambito', ['taller', 'interno']);

        Schema::create('seguridad.permisos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 80)->unique();
            $table->string('nombre', 160);
            $table->string('modulo', 40)->index();
            $table->string('ambito', 10);
            $table->timestampsTz();
        });
        Esquema::valoresPermitidos('seguridad.permisos', 'ambito', ['taller', 'interno']);

        Schema::create('seguridad.rol_permiso', function (Blueprint $table) {
            $table->foreignId('rol_id')->constrained('seguridad.roles')->cascadeOnDelete();
            $table->foreignId('permiso_id')->constrained('seguridad.permisos')->cascadeOnDelete();
            $table->primary(['rol_id', 'permiso_id']);
        });

        Schema::create('seguridad.usuarios', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            $table->string('nombre', 120);
            $table->string('correo', 190)->unique();
            $table->string('telefono', 30)->nullable();
            // Nulo hasta que la persona activa su cuenta desde la invitación.
            $table->string('password')->nullable();
            $table->string('tipo', 10);
            $table->string('estado', 15)->default('pendiente');
            // Solo para el equipo interno de Crokis; el rol en un taller vive en la membresía.
            $table->foreignId('rol_interno_id')->nullable()->constrained('seguridad.roles')->restrictOnDelete();
            $table->string('foto_ruta')->nullable();
            $table->timestampTz('activado_at')->nullable();
            $table->timestampTz('ultimo_ingreso_at')->nullable();
            $table->ipAddress('ultimo_ingreso_ip')->nullable();
            $table->timestampTz('password_cambiada_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tipo', 'estado']);
        });
        Esquema::valoresPermitidos('seguridad.usuarios', 'tipo', ['taller', 'interno']);
        Esquema::valoresPermitidos('seguridad.usuarios', 'estado', ['pendiente', 'activo', 'desactivado']);
        Esquema::restriccion('seguridad.usuarios', 'seguridad_usuarios_correo_minusculas', 'correo = lower(correo)');
        Esquema::restriccion(
            'seguridad.usuarios',
            'seguridad_usuarios_rol_interno_coherente',
            "(tipo = 'interno') = (rol_interno_id IS NOT NULL)",
        );
        Esquema::restriccion(
            'seguridad.usuarios',
            'seguridad_usuarios_activo_con_password',
            "estado <> 'activo' OR password IS NOT NULL",
        );

        // Forma fija del broker de contraseñas del framework (columnas en inglés).
        Schema::create('seguridad.tokens_restablecimiento', function (Blueprint $table) {
            $table->string('email', 190)->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguridad.tokens_restablecimiento');
        Schema::dropIfExists('seguridad.usuarios');
        Schema::dropIfExists('seguridad.rol_permiso');
        Schema::dropIfExists('seguridad.permisos');
        Schema::dropIfExists('seguridad.roles');
    }
};
