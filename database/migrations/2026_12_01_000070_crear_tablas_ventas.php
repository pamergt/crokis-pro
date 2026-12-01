<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ventas: clientes (registros internos del taller, no inician sesión) y
 * pedidos con sus ítems, mockups e historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventas.clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            $table->string('nombre', 160);
            $table->string('tipo', 15)->default('empresa');
            $table->string('contacto', 120)->nullable();
            $table->string('puesto', 120)->nullable();
            $table->string('telefono', 20);
            $table->string('correo', 190)->nullable();
            $table->string('nit', 20)->nullable();
            $table->string('direccion', 255)->nullable();
            $table->string('forma_pago', 15)->default('anticipo_50');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['taller_id', 'nombre']);
        });
        Esquema::valoresPermitidos('ventas.clientes', 'tipo', ['empresa', 'colegio', 'institucion', 'evento', 'persona']);
        Esquema::valoresPermitidos('ventas.clientes', 'forma_pago', ['contado', 'anticipo_50', 'anticipo_70', 'credito_30', 'credito_60']);

        Schema::create('ventas.notas_cliente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('ventas.clientes')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->text('texto');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['cliente_id', 'created_at']);
        });

        // Precio especial acordado con un cliente para un servicio.
        Schema::create('ventas.precios_cliente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('ventas.clientes')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('catalogo.servicios')->cascadeOnDelete();
            $table->unsignedBigInteger('precio_centavos');
            $table->timestampsTz();

            $table->unique(['cliente_id', 'servicio_id']);
        });

        Schema::create('ventas.pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            // Correlativo por taller; en pantalla se muestra como PD-####.
            $table->unsignedInteger('numero');
            $table->foreignId('cliente_id')->constrained('ventas.clientes')->restrictOnDelete();
            $table->string('estado', 20)->default('recibido');
            $table->string('forma_entrega', 10)->default('taller');
            $table->date('fecha_entrega');
            $table->time('hora_entrega')->nullable();
            $table->string('forma_pago', 15)->nullable();
            $table->unsignedBigInteger('total_centavos')->default(0);
            $table->unsignedBigInteger('costo_materiales_centavos')->nullable();
            $table->unsignedBigInteger('costo_mano_obra_centavos')->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampTz('entregado_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['taller_id', 'numero']);
            $table->index(['taller_id', 'estado']);
            $table->index(['taller_id', 'fecha_entrega']);
            $table->index(['taller_id', 'cliente_id']);
            $table->index(['taller_id', 'forma_entrega', 'estado']);
        });
        Esquema::valoresPermitidos('ventas.pedidos', 'estado', [
            'borrador', 'recibido', 'aprobado', 'en_produccion', 'listo',
            'listo_para_entregar', 'entregado_en_taller', 'rechazado',
        ]);
        Esquema::valoresPermitidos('ventas.pedidos', 'forma_entrega', ['taller', 'domicilio']);
        Esquema::valoresPermitidos('ventas.pedidos', 'forma_pago', ['contado', 'anticipo_50', 'anticipo_70', 'credito_30', 'credito_60']);

        Schema::create('ventas.pedido_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('ventas.pedidos')->cascadeOnDelete();
            $table->foreignId('servicio_id')->nullable()->constrained('catalogo.servicios')->nullOnDelete();
            $table->string('descripcion', 255);
            $table->string('tecnica_detalle', 120)->nullable();
            $table->unsignedInteger('cantidad');
            // Valores de las características de la categoría para este pedido.
            $table->jsonb('especificacion')->default('{}');
            // Cantidad por talla: {"S": 60, "M": 120}.
            $table->jsonb('tallas')->default('{}');
            // El precio se copia al pedido: los cambios del catálogo no tocan lo ya cotizado.
            $table->unsignedBigInteger('precio_unitario_centavos');
            $table->unsignedBigInteger('precio_especial_centavos')->nullable();
            $table->timestampsTz();

            $table->index('pedido_id');
            $table->index(['taller_id', 'servicio_id']);
        });
        Esquema::restriccion('ventas.pedido_items', 'ventas_pedido_items_cantidad_valida', 'cantidad >= 1');

        Schema::create('ventas.archivos_arte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('pedido_item_id')->constrained('ventas.pedido_items')->cascadeOnDelete();
            $table->string('nombre', 255);
            $table->string('ruta');
            $table->string('tipo_mime', 100);
            $table->unsignedBigInteger('tamano_bytes');
            $table->foreignId('subido_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('ventas.mockups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('ventas.pedidos')->cascadeOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('estado', 22)->default('esperando_aprobacion');
            $table->string('archivo_ruta')->nullable();
            $table->timestampTz('enviado_at')->nullable();
            $table->timestampTz('aprobado_at')->nullable();
            $table->timestampsTz();

            $table->unique(['pedido_id', 'version']);
        });
        Esquema::valoresPermitidos('ventas.mockups', 'estado', ['esperando_aprobacion', 'aprobado', 'rechazado']);

        Schema::create('ventas.pedido_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('ventas.pedidos')->cascadeOnDelete();
            $table->string('evento', 40);
            $table->string('etiqueta', 120);
            $table->string('detalle', 255)->nullable();
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20)->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampTz('ocurrido_at')->useCurrent();

            $table->index(['pedido_id', 'ocurrido_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventas.pedido_historial');
        Schema::dropIfExists('ventas.mockups');
        Schema::dropIfExists('ventas.archivos_arte');
        Schema::dropIfExists('ventas.pedido_items');
        Schema::dropIfExists('ventas.pedidos');
        Schema::dropIfExists('ventas.precios_cliente');
        Schema::dropIfExists('ventas.notas_cliente');
        Schema::dropIfExists('ventas.clientes');
    }
};
