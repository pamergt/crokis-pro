<?php

use App\Support\BaseDatos\Esquema;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El cobro recurrente de las suscripciones (`crokis:renovar-suscripciones`).
 *
 * Las facturas de la suscripción del taller ganan lo que hace falta para
 * imprimirlas y para no duplicar el cobro de un periodo:
 *
 *  - `uuid`: se identifican en las URL por él, nunca por el id numérico;
 *  - `numero`: correlativo de toda la plataforma, de una secuencia de la base
 *    (los talleres solo ven sus filas, así que un MAX() no serviría);
 *  - `periodo_inicia_el` y `periodo_termina_el`: el periodo que cubre el cobro;
 *  - `descuento_centavos` y `cupon_codigo`: lo que descontó el cupón del precio
 *    de lista (el subtotal ya viene con el descuento puesto);
 *  - un índice único por suscripción y periodo (sin contar las anuladas):
 *    aunque el comando corra dos veces a la vez, el periodo se factura una vez.
 *
 * Además, `plataforma.avisos_de_cobro` anota cada aviso de cobro que se le
 * dejó a un taller (el previo y el de mora), para no repetirlo.
 *
 * Aditiva: las facturas que ya existen reciben su número y quedan sin periodo ni descuento.
 */
return new class extends Migration
{
    private const SECUENCIA = 'plataforma.facturas_numero_seq';

    public function up(): void
    {
        DB::statement('CREATE SEQUENCE IF NOT EXISTS '.self::SECUENCIA);

        Schema::table('plataforma.facturas', function (Blueprint $table) {
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            $table->unsignedBigInteger('numero')->nullable();
            $table->date('periodo_inicia_el')->nullable();
            $table->date('periodo_termina_el')->nullable();
            $table->unsignedBigInteger('descuento_centavos')->default(0);
            $table->string('cupon_codigo', 40)->nullable();
        });

        // Las facturas de antes se numeran en el orden en que se crearon.
        app(ContextoTaller::class)->comoPlataforma(function (): void {
            DB::statement(
                'UPDATE plataforma.facturas f SET numero = r.n '
                .'FROM (SELECT id, row_number() OVER (ORDER BY id) AS n FROM plataforma.facturas) r WHERE f.id = r.id'
            );
        });

        DB::statement("SELECT setval('".self::SECUENCIA."', COALESCE((SELECT max(numero) FROM plataforma.facturas), 0) + 1, false)");
        DB::statement("ALTER TABLE plataforma.facturas ALTER COLUMN numero SET DEFAULT nextval('".self::SECUENCIA."')");
        DB::statement('ALTER TABLE plataforma.facturas ALTER COLUMN numero SET NOT NULL');
        DB::statement('ALTER SEQUENCE '.self::SECUENCIA.' OWNED BY plataforma.facturas.numero');
        DB::statement('CREATE UNIQUE INDEX plataforma_facturas_numero_unico ON plataforma.facturas (numero)');

        Esquema::restriccion('plataforma.facturas', 'plataforma_facturas_periodo_coherente', 'periodo_termina_el IS NULL OR (periodo_inicia_el IS NOT NULL AND periodo_termina_el >= periodo_inicia_el)');
        DB::statement(
            'CREATE UNIQUE INDEX plataforma_facturas_un_cobro_por_periodo ON plataforma.facturas (suscripcion_id, periodo_inicia_el) '
            ."WHERE periodo_inicia_el IS NOT NULL AND estado <> 'anulada'"
        );

        Schema::create('plataforma.avisos_de_cobro', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('suscripcion_id')->constrained('plataforma.suscripciones')->cascadeOnDelete();
            $table->string('tipo', 10);
            // El próximo cobro de la suscripción con el que se avisó: al pagarse y avanzar, el aviso vuelve a valer.
            $table->date('cobro_el');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['suscripcion_id', 'tipo', 'cobro_el'], 'avisos_de_cobro_clave_unica');
            $table->index('taller_id');
        });

        Esquema::valoresPermitidos('plataforma.avisos_de_cobro', 'tipo', ['previo', 'mora']);
        Esquema::protegerPorTaller('plataforma.avisos_de_cobro');
    }

    public function down(): void
    {
        Schema::dropIfExists('plataforma.avisos_de_cobro');

        DB::statement('DROP INDEX IF EXISTS plataforma.plataforma_facturas_un_cobro_por_periodo');
        DB::statement('ALTER TABLE plataforma.facturas DROP CONSTRAINT IF EXISTS plataforma_facturas_periodo_coherente');
        DB::statement('DROP INDEX IF EXISTS plataforma.plataforma_facturas_numero_unico');

        Schema::table('plataforma.facturas', function (Blueprint $table) {
            $table->dropColumn(['uuid', 'numero', 'periodo_inicia_el', 'periodo_termina_el', 'descuento_centavos', 'cupon_codigo']);
        });

        DB::statement('DROP SEQUENCE IF EXISTS '.self::SECUENCIA);
    }
};
