<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos básicos del taller. La tabla ya guardaba concepto, monto, fecha,
 * proveedor y nota; acá se le agrega lo que pide la pantalla:
 *   - `uuid`, para pedir un gasto por él y nunca por el id numérico;
 *   - la anulación (cuándo y por qué), como en los pagos: un gasto no se borra;
 *   - la categoría pasa a ser obligatoria y de lista cerrada.
 *
 * Los gastos que ya existieran sin categoría, o con una que no está en la
 * lista, quedan como «otros». Con Row-Level Security forzado esa corrección
 * necesita el ámbito de plataforma, que se fija solo para esta transacción.
 */
return new class extends Migration
{
    /** Valores de `App\Enums\CategoriaDeGasto`, copiados a propósito: una migración no cambia con el código. */
    private const CATEGORIAS = ['insumos', 'mantenimiento', 'servicios', 'renta', 'nomina', 'transporte', 'otros'];

    public function up(): void
    {
        Schema::table('finanzas.gastos', function (Blueprint $table) {
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            $table->timestampTz('anulado_at')->nullable();
            $table->string('motivo_anulacion', 255)->nullable();
        });

        DB::statement("SELECT set_config('app.ambito', 'plataforma', true)");
        DB::table('finanzas.gastos')
            ->whereNull('categoria')
            ->orWhereNotIn('categoria', self::CATEGORIAS)
            ->update(['categoria' => 'otros']);

        Schema::table('finanzas.gastos', function (Blueprint $table) {
            $table->string('categoria', 40)->nullable(false)->change();
        });
        Esquema::valoresPermitidos('finanzas.gastos', 'categoria', self::CATEGORIAS);
        Esquema::restriccion('finanzas.gastos', 'finanzas_gastos_anulacion_con_motivo', 'anulado_at IS NULL OR motivo_anulacion IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE finanzas.gastos DROP CONSTRAINT IF EXISTS finanzas_gastos_anulacion_con_motivo');
        DB::statement('ALTER TABLE finanzas.gastos DROP CONSTRAINT IF EXISTS finanzas_gastos_categoria_valores');

        Schema::table('finanzas.gastos', function (Blueprint $table) {
            $table->string('categoria', 40)->nullable()->change();
        });
        Schema::table('finanzas.gastos', function (Blueprint $table) {
            $table->dropColumn(['uuid', 'anulado_at', 'motivo_anulacion']);
        });
    }
};
