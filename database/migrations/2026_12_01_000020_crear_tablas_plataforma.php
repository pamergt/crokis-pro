<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * plataforma: lo que opera el equipo de Crokis. Talleres (tenants), planes,
 * cupones, suscripciones, facturación, transportistas y feature flags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plataforma.planes', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 80);
            $table->string('descripcion', 255)->nullable();
            $table->unsignedBigInteger('precio_mensual_centavos')->default(0);
            $table->unsignedBigInteger('precio_anual_centavos')->default(0);
            // Nulo = sin límite.
            $table->unsignedInteger('limite_usuarios')->nullable();
            $table->unsignedInteger('limite_pedidos_mes')->nullable();
            $table->unsignedInteger('limite_maquinas')->nullable();
            $table->unsignedInteger('limite_talleres')->default(1);
            $table->boolean('incluye_reportes')->default(true);
            $table->boolean('incluye_inventario')->default(true);
            $table->boolean('incluye_capacidad')->default(true);
            $table->boolean('incluye_soporte_prioritario')->default(false);
            // Oculto = solo se puede asignar desde el panel admin.
            $table->boolean('visible')->default(true);
            $table->boolean('es_base')->default(false);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::create('plataforma.talleres', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            $table->string('nombre', 120);
            $table->text('descripcion')->nullable();
            $table->string('nit', 20)->nullable();
            $table->string('departamento', 40)->nullable();
            $table->string('municipio_zona', 80)->nullable();
            $table->string('direccion', 255)->nullable();
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->string('radio_entrega', 10)->nullable();
            $table->jsonb('zonas_entrega')->default('[]');
            $table->string('telefono', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('correo', 190)->nullable();
            $table->string('logo_ruta')->nullable();

            $table->string('estado', 15)->default('pendiente');
            $table->string('estado_previo', 15)->nullable();
            $table->timestampTz('suspendido_at')->nullable();
            $table->string('motivo_suspension', 255)->nullable();
            $table->timestampTz('ultima_actividad_at')->nullable();

            $table->string('verificacion_estado', 15)->nullable();
            $table->string('verificacion_documento_ruta')->nullable();
            $table->string('onboarding_paso', 20)->nullable();
            $table->timestampTz('onboarding_completado_at')->nullable();

            // Preferencias del taller.
            $table->char('moneda', 3)->default('GTQ');
            $table->string('iva_modo', 10)->default('incluido');
            $table->decimal('iva_porcentaje', 5, 2)->default(12);
            $table->boolean('redondear_totales')->default(false);
            $table->string('formato_fecha', 12)->default('DD/MM/AAAA');
            $table->string('formato_numero', 12)->default('1,234.56');
            $table->string('zona_horaria', 40)->default('America/Guatemala');

            // Correlativo de pedidos por taller (PD-####).
            $table->unsignedInteger('siguiente_numero_pedido')->default(1001);

            $table->foreignId('creado_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('estado');
            $table->index('ultima_actividad_at');
        });
        Esquema::valoresPermitidos('plataforma.talleres', 'estado', ['pendiente', 'activo', 'suspendido']);
        Esquema::valoresPermitidos('plataforma.talleres', 'iva_modo', ['incluido', 'separado', 'sin_iva']);
        Esquema::valoresPermitidos('plataforma.talleres', 'radio_entrega', ['5', '10', '15', '25', 'ciudad', 'pais']);
        Esquema::valoresPermitidos('plataforma.talleres', 'verificacion_estado', ['pendiente', 'en_revision', 'verificado']);

        Schema::create('plataforma.taller_horarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            // 1 = lunes … 7 = domingo (ISO 8601).
            $table->unsignedSmallInteger('dia_semana');
            $table->boolean('abierto')->default(true);
            $table->time('desde')->nullable();
            $table->time('hasta')->nullable();
            // Horas de producción disponibles ese día (base del calendario de carga).
            $table->unsignedSmallInteger('horas_produccion')->default(0);
            $table->timestampsTz();

            $table->unique(['taller_id', 'dia_semana']);
        });
        Esquema::restriccion('plataforma.taller_horarios', 'plataforma_taller_horarios_dia_valido', 'dia_semana BETWEEN 1 AND 7');
        Esquema::restriccion(
            'plataforma.taller_horarios',
            'plataforma_taller_horarios_rango_valido',
            'NOT abierto OR (desde IS NOT NULL AND hasta IS NOT NULL AND hasta > desde)',
        );

        Schema::create('plataforma.cupones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('tipo', 15);
            // Porcentaje (1–100), centavos o meses, según el tipo.
            $table->unsignedBigInteger('valor');
            // Nulo = sin límite de usos.
            $table->unsignedInteger('limite_usos')->nullable();
            $table->unsignedInteger('usos')->default(0);
            $table->date('valido_desde');
            $table->date('valido_hasta');
            $table->boolean('activo')->default(true);
            // Verdadero = aplica a todos los planes de pago.
            $table->boolean('aplica_a_todos')->default(false);
            $table->timestampsTz();
        });
        Esquema::valoresPermitidos('plataforma.cupones', 'tipo', ['porcentaje', 'monto_fijo', 'meses_gratis']);
        Esquema::restriccion('plataforma.cupones', 'plataforma_cupones_codigo_formato', "codigo ~ '^[A-Z0-9]{4,}$'");
        Esquema::restriccion('plataforma.cupones', 'plataforma_cupones_valor_valido', "valor > 0 AND (tipo <> 'porcentaje' OR valor <= 100)");
        Esquema::restriccion('plataforma.cupones', 'plataforma_cupones_vigencia_valida', 'valido_hasta >= valido_desde');

        Schema::create('plataforma.cupon_plan', function (Blueprint $table) {
            $table->foreignId('cupon_id')->constrained('plataforma.cupones')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plataforma.planes')->cascadeOnDelete();
            $table->primary(['cupon_id', 'plan_id']);
        });

        Schema::create('plataforma.suscripciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plataforma.planes')->restrictOnDelete();
            $table->foreignId('cupon_id')->nullable()->constrained('plataforma.cupones')->nullOnDelete();
            $table->string('ciclo', 12)->default('sin_cobro');
            $table->string('estado', 12)->default('al_dia');
            $table->unsignedBigInteger('monto_centavos')->default(0);
            $table->date('inicia_el');
            $table->date('proximo_cobro_el')->nullable();
            $table->date('prueba_termina_el')->nullable();
            $table->timestampTz('cancelada_at')->nullable();
            // Una sola suscripción vigente por taller; las anteriores quedan como historial.
            $table->boolean('vigente')->default(true);
            $table->timestampsTz();

            $table->index(['estado', 'vigente']);
            $table->index('plan_id');
        });
        Esquema::valoresPermitidos('plataforma.suscripciones', 'ciclo', ['mensual', 'anual', 'prueba', 'sin_cobro']);
        Esquema::valoresPermitidos('plataforma.suscripciones', 'estado', ['al_dia', 'pendiente', 'prueba', 'cancelada']);
        DB::statement('CREATE UNIQUE INDEX plataforma_suscripciones_una_vigente ON plataforma.suscripciones (taller_id) WHERE vigente');

        Schema::create('plataforma.facturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('suscripcion_id')->nullable()->constrained('plataforma.suscripciones')->nullOnDelete();
            $table->date('fecha');
            $table->string('concepto', 160);
            $table->string('nit', 20)->nullable();
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('iva_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos');
            $table->string('estado', 10)->default('pendiente');
            $table->timestampTz('pagada_at')->nullable();
            $table->string('pdf_ruta')->nullable();
            $table->timestampsTz();

            $table->index(['taller_id', 'fecha']);
        });
        Esquema::valoresPermitidos('plataforma.facturas', 'estado', ['pendiente', 'pagada', 'anulada']);
        Esquema::restriccion('plataforma.facturas', 'plataforma_facturas_total_coherente', 'total_centavos = subtotal_centavos + iva_centavos');

        // Nunca se guarda el número completo de la tarjeta: solo lo que devuelve la pasarela.
        Schema::create('plataforma.metodos_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->string('marca', 12);
            $table->char('ultimos4', 4);
            $table->unsignedSmallInteger('mes_vence');
            $table->unsignedSmallInteger('anio_vence');
            $table->string('nombre_titular', 120);
            $table->boolean('principal')->default(false);
            $table->string('referencia_pasarela')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        Esquema::valoresPermitidos('plataforma.metodos_pago', 'marca', ['visa', 'mastercard', 'amex', 'discover', 'diners']);
        Esquema::restriccion('plataforma.metodos_pago', 'plataforma_metodos_pago_ultimos4_formato', "ultimos4 ~ '^[0-9]{4}$'");
        Esquema::restriccion('plataforma.metodos_pago', 'plataforma_metodos_pago_mes_valido', 'mes_vence BETWEEN 1 AND 12');
        DB::statement(
            'CREATE UNIQUE INDEX plataforma_metodos_pago_una_principal ON plataforma.metodos_pago (taller_id) '
            .'WHERE principal AND deleted_at IS NULL'
        );

        // Lista global que consumen todos los talleres en Entregas.
        Schema::create('plataforma.transportistas', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 80);
            $table->string('cobertura', 120)->nullable();
            $table->string('prefijo_guia', 12)->nullable();
            $table->string('rastreo', 160)->nullable();
            $table->boolean('activo')->default(true);
            $table->boolean('es_base')->default(false);
            // Fijo = no se puede apagar («Mensajero propio del taller»).
            $table->boolean('es_fijo')->default(false);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestampsTz();
        });

        Schema::create('plataforma.feature_flags', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 80)->unique();
            $table->string('etiqueta', 120);
            $table->string('descripcion', 255)->nullable();
            $table->boolean('encendido')->default(false);
            $table->string('alcance', 12)->default('todos');
            $table->string('alcance_descripcion', 120)->nullable();
            $table->timestampsTz();
        });
        Esquema::valoresPermitidos('plataforma.feature_flags', 'alcance', ['todos', 'planes', 'talleres', 'nuevos', 'interno']);

        Schema::create('plataforma.feature_flag_plan', function (Blueprint $table) {
            $table->foreignId('feature_flag_id')->constrained('plataforma.feature_flags')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plataforma.planes')->cascadeOnDelete();
            $table->primary(['feature_flag_id', 'plan_id']);
        });

        Schema::create('plataforma.feature_flag_taller', function (Blueprint $table) {
            $table->foreignId('feature_flag_id')->constrained('plataforma.feature_flags')->cascadeOnDelete();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->primary(['feature_flag_id', 'taller_id']);
        });

        // Configuración general de la plataforma (clave → valor).
        Schema::create('plataforma.ajustes', function (Blueprint $table) {
            $table->string('clave', 80)->primary();
            $table->jsonb('valor');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plataforma.ajustes');
        Schema::dropIfExists('plataforma.feature_flag_taller');
        Schema::dropIfExists('plataforma.feature_flag_plan');
        Schema::dropIfExists('plataforma.feature_flags');
        Schema::dropIfExists('plataforma.transportistas');
        Schema::dropIfExists('plataforma.metodos_pago');
        Schema::dropIfExists('plataforma.facturas');
        Schema::dropIfExists('plataforma.suscripciones');
        Schema::dropIfExists('plataforma.cupon_plan');
        Schema::dropIfExists('plataforma.cupones');
        Schema::dropIfExists('plataforma.taller_horarios');
        Schema::dropIfExists('plataforma.talleres');
        Schema::dropIfExists('plataforma.planes');
    }
};
