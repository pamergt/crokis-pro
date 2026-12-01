<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * inventario: insumos y prendas en blanco, con sus movimientos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventario.insumos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->string('nombre', 160);
            $table->string('categoria', 20);
            $table->string('unidad', 12);
            $table->decimal('existencia', 12, 2)->default(0);
            $table->decimal('punto_reorden', 12, 2)->default(0);
            $table->unsignedBigInteger('costo_unitario_centavos')->default(0);
            $table->string('proveedor', 120)->nullable();
            $table->boolean('avisar_reorden')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['taller_id', 'categoria']);
        });
        Esquema::valoresPermitidos('inventario.insumos', 'categoria', [
            'prendas', 'tintas', 'hilos', 'films_transfers', 'vinil', 'consumibles',
        ]);
        Esquema::valoresPermitidos('inventario.insumos', 'unidad', [
            'unidades', 'galones', 'litros', 'conos', 'rollos', 'kilos', 'metros',
        ]);
        Esquema::restriccion('inventario.insumos', 'inventario_insumos_existencia_valida', 'existencia >= 0 AND punto_reorden >= 0');

        Schema::create('inventario.movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('insumo_id')->constrained('inventario.insumos')->restrictOnDelete();
            $table->string('tipo', 10);
            // En un ajuste, la cantidad es lo contado y reemplaza la existencia.
            $table->decimal('cantidad', 12, 2);
            $table->decimal('existencia_resultante', 12, 2);
            $table->string('motivo', 30);
            $table->string('nota', 255)->nullable();
            $table->unsignedBigInteger('costo_centavos')->nullable();
            $table->foreignId('pedido_id')->nullable()->constrained('ventas.pedidos')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampTz('ocurrido_at')->useCurrent();

            $table->index(['insumo_id', 'ocurrido_at']);
            $table->index(['taller_id', 'ocurrido_at']);
        });
        Esquema::valoresPermitidos('inventario.movimientos', 'tipo', ['entrada', 'salida', 'ajuste']);
        Esquema::valoresPermitidos('inventario.movimientos', 'motivo', [
            'compra', 'devolucion_produccion', 'conteo_fisico', 'consumo_pedido',
            'merma', 'muestra', 'correccion_captura', 'otro',
        ]);
        Esquema::restriccion('inventario.movimientos', 'inventario_movimientos_cantidad_valida', 'cantidad >= 0 AND existencia_resultante >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario.movimientos');
        Schema::dropIfExists('inventario.insumos');
    }
};
