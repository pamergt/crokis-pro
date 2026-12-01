<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * catalogo: lo que el taller vende. La categoría define qué características
 * existen; el servicio las hereda y solo guarda su valor, nunca al revés.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Listas globales, iguales para todos los talleres.
        Schema::create('catalogo.tecnicas', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30)->unique();
            $table->string('nombre', 80);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activa')->default(true);
            $table->timestampsTz();
        });

        Schema::create('catalogo.caracteristicas', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30)->unique();
            $table->string('etiqueta', 80);
            $table->string('ejemplo', 120)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestampsTz();
        });

        Schema::create('catalogo.categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('tecnica_id')->nullable()->constrained('catalogo.tecnicas')->nullOnDelete();
            $table->string('nombre', 80);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement(
            'CREATE UNIQUE INDEX catalogo_categorias_nombre_unico ON catalogo.categorias (taller_id, lower(nombre)) '
            .'WHERE deleted_at IS NULL'
        );

        Schema::create('catalogo.categoria_caracteristica', function (Blueprint $table) {
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('categoria_id')->constrained('catalogo.categorias')->cascadeOnDelete();
            $table->foreignId('caracteristica_id')->constrained('catalogo.caracteristicas')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->primary(['categoria_id', 'caracteristica_id']);
        });

        Schema::create('catalogo.servicios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('categoria_id')->constrained('catalogo.categorias')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->string('tipo_producto', 20)->default('playera');
            $table->string('sustrato', 160)->nullable();
            // Días hábiles que se suman a la fecha de entrega al cotizar.
            $table->unsignedSmallInteger('dias_produccion')->default(0);
            $table->unsignedInteger('cantidad_minima')->default(1);
            $table->boolean('activo')->default(true);
            $table->jsonb('colores')->default('[]');
            $table->jsonb('tallas')->default('[]');
            // Valor de texto por cada característica heredada de la categoría.
            $table->jsonb('valores_caracteristicas')->default('{}');
            $table->boolean('requiere_mockup')->default(true);
            $table->boolean('cobrar_tinta_adicional')->default(false);
            $table->boolean('respetar_minimo')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['taller_id', 'categoria_id', 'activo']);
        });
        Esquema::valoresPermitidos('catalogo.servicios', 'tipo_producto', [
            'playera', 'polo', 'sudadero', 'overol', 'gorra', 'delantal',
            'bolsa_manta', 'toalla', 'taza', 'llavero', 'otro',
        ]);
        Esquema::restriccion('catalogo.servicios', 'catalogo_servicios_minimo_valido', 'cantidad_minima >= 1');

        Schema::create('catalogo.escalas_precio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('catalogo.servicios')->cascadeOnDelete();
            $table->unsignedInteger('desde');
            // Nulo = sin tope.
            $table->unsignedInteger('hasta')->nullable();
            $table->unsignedBigInteger('precio_centavos');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestampsTz();

            $table->index(['servicio_id', 'desde']);
        });
        Esquema::restriccion('catalogo.escalas_precio', 'catalogo_escalas_precio_rango_valido', 'desde >= 1 AND (hasta IS NULL OR hasta >= desde)');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo.escalas_precio');
        Schema::dropIfExists('catalogo.servicios');
        Schema::dropIfExists('catalogo.categoria_caracteristica');
        Schema::dropIfExists('catalogo.categorias');
        Schema::dropIfExists('catalogo.caracteristicas');
        Schema::dropIfExists('catalogo.tecnicas');
    }
};
