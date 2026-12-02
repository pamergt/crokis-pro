<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El IVA y el redondeo con que se registró un pedido, congelados: cambiar la
 * preferencia del taller después no altera los pedidos ya hechos.
 *
 *  - `iva_centavos`: el IVA que se suma al subtotal (solo con «IVA por
 *    separado»); 0 cuando los precios ya lo traen o el taller no lo cobra;
 *  - `iva_porcentaje`: el porcentaje con que se calculó (0 si no hay IVA);
 *  - `redondeo_centavos`: lo que se sumó o restó para dejar el total en un
 *    quetzal exacto (de −49 a +50 centavos; 0 si el taller no redondea).
 *
 * `total_centavos` sigue siendo lo que el cliente debe: subtotal + IVA + redondeo.
 * Aditiva: los pedidos que ya existen quedan sin IVA ni redondeo.
 */
return new class extends Migration
{
    private const TABLA = 'ventas.pedidos';

    public function up(): void
    {
        Schema::table(self::TABLA, function (Blueprint $table) {
            $table->bigInteger('iva_centavos')->default(0);
            $table->decimal('iva_porcentaje', 5, 2)->default(0);
            $table->bigInteger('redondeo_centavos')->default(0);
        });

        Esquema::restriccion(self::TABLA, 'ventas_pedidos_iva_centavos_no_negativo', 'iva_centavos >= 0');
        Esquema::restriccion(self::TABLA, 'ventas_pedidos_iva_porcentaje_rango', 'iva_porcentaje BETWEEN 0 AND 100');
        Esquema::restriccion(self::TABLA, 'ventas_pedidos_redondeo_al_quetzal', 'redondeo_centavos BETWEEN -50 AND 50');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ventas.pedidos DROP CONSTRAINT IF EXISTS ventas_pedidos_redondeo_al_quetzal');
        DB::statement('ALTER TABLE ventas.pedidos DROP CONSTRAINT IF EXISTS ventas_pedidos_iva_porcentaje_rango');
        DB::statement('ALTER TABLE ventas.pedidos DROP CONSTRAINT IF EXISTS ventas_pedidos_iva_centavos_no_negativo');

        Schema::table(self::TABLA, function (Blueprint $table) {
            $table->dropColumn(['iva_centavos', 'iva_porcentaje', 'redondeo_centavos']);
        });
    }
};
