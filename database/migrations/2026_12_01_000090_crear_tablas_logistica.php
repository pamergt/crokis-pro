<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * logistica: entregas a domicilio. Las fases se mueven a mano; no hay
 * integración con transportistas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logistica.envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            // Un envío por pedido a domicilio.
            $table->foreignId('pedido_id')->unique()->constrained('ventas.pedidos')->cascadeOnDelete();
            $table->string('modo', 10)->default('mensajero');
            $table->foreignId('transportista_id')->constrained('plataforma.transportistas')->restrictOnDelete();
            // Obligatoria en envíos nacionales a partir de la fase «Guía generada».
            $table->string('guia', 60)->nullable();
            $table->string('mensajero_nombre', 120)->nullable();
            $table->string('destino', 255)->nullable();
            $table->date('llegada_comprometida_el')->nullable();
            $table->unsignedSmallInteger('bultos')->nullable();
            $table->decimal('peso_kg', 8, 2)->nullable();
            $table->unsignedBigInteger('costo_centavos')->nullable();
            $table->string('paga', 10)->default('cliente');
            $table->string('fase', 15)->default('por_empacar');
            $table->timestampTz('cliente_avisado_at')->nullable();
            $table->timestampTz('entregado_at')->nullable();
            $table->timestampsTz();

            $table->index(['taller_id', 'fase']);
            $table->index(['taller_id', 'modo']);
        });
        Esquema::valoresPermitidos('logistica.envios', 'modo', ['mensajero', 'nacional']);
        Esquema::valoresPermitidos('logistica.envios', 'paga', ['cliente', 'taller']);
        Esquema::valoresPermitidos('logistica.envios', 'fase', [
            'por_empacar', 'empacado', 'guia_generada', 'recolectado',
            'en_transito', 'entregado', 'devuelto',
        ]);

        Schema::create('logistica.envio_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('envio_id')->constrained('logistica.envios')->cascadeOnDelete();
            $table->string('fase_anterior', 15)->nullable();
            $table->string('fase_nueva', 15);
            $table->string('nota', 255)->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampTz('ocurrido_at')->useCurrent();

            $table->index(['envio_id', 'ocurrido_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logistica.envio_historial');
        Schema::dropIfExists('logistica.envios');
    }
};
