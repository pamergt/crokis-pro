<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * produccion: máquinas, capacidad por técnica y programación de pedidos.
 * Es la base del cálculo de carga y de la fecha de entrega sugerida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produccion.maquinas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('tecnica_id')->constrained('catalogo.tecnicas')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->string('nombre_corto', 40)->nullable();
            $table->string('tipo', 80);
            $table->string('marca_modelo', 120)->nullable();
            $table->string('detalles', 255)->nullable();
            $table->unsignedSmallInteger('cantidad')->default(1);
            // Inactiva = en mantenimiento: no se le programan trabajos.
            $table->boolean('activa')->default(true);
            $table->unsignedInteger('piezas_por_hora')->nullable();
            $table->unsignedSmallInteger('horas_por_semana')->nullable();
            // Pares [etiqueta, valor] que se muestran en la ficha de la máquina.
            $table->jsonb('especificaciones')->default('[]');
            $table->date('mantenimiento_desde')->nullable();
            $table->string('nota_mantenimiento', 255)->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['taller_id', 'tecnica_id', 'activa']);
        });
        Esquema::restriccion('produccion.maquinas', 'produccion_maquinas_cantidad_valida', 'cantidad >= 1');
        Esquema::restriccion('produccion.maquinas', 'produccion_maquinas_horas_validas', 'horas_por_semana IS NULL OR horas_por_semana <= 168');

        Schema::create('produccion.capacidades_tecnica', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('tecnica_id')->constrained('catalogo.tecnicas')->restrictOnDelete();
            $table->unsignedInteger('declarada_piezas_semana');
            // Medición de las últimas cuatro semanas.
            $table->unsignedInteger('real_piezas_semana')->nullable();
            $table->jsonb('limites')->default('[]');
            $table->timestampsTz();

            $table->unique(['taller_id', 'tecnica_id']);
        });
        Esquema::restriccion('produccion.capacidades_tecnica', 'produccion_capacidades_declarada_valida', 'declarada_piezas_semana > 0');

        Schema::create('produccion.programaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('ventas.pedidos')->cascadeOnDelete();
            // Sin máquina ni fecha = trabajo en la bandeja «sin asignar».
            $table->foreignId('maquina_id')->nullable()->constrained('produccion.maquinas')->nullOnDelete();
            $table->foreignId('responsable_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->date('fecha')->nullable();
            $table->unsignedSmallInteger('horas');
            $table->unsignedSmallInteger('estacion')->nullable();
            $table->string('estado', 12)->default('pendiente');
            $table->timestampsTz();

            $table->index(['taller_id', 'fecha']);
            $table->index(['maquina_id', 'fecha']);
            $table->index(['responsable_id', 'estado']);
        });
        Esquema::valoresPermitidos('produccion.programaciones', 'estado', ['pendiente', 'en_curso', 'terminada']);
        Esquema::restriccion('produccion.programaciones', 'produccion_programaciones_horas_validas', 'horas BETWEEN 1 AND 24');
        DB::statement(
            'CREATE INDEX produccion_programaciones_sin_asignar ON produccion.programaciones (taller_id) '
            .'WHERE maquina_id IS NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('produccion.programaciones');
        Schema::dropIfExists('produccion.capacidades_tecnica');
        Schema::dropIfExists('produccion.maquinas');
    }
};
