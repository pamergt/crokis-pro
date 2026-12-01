<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reportes cuenta los pedidos entregados de un taller por el instante de la
 * entrega. Un índice parcial solo con esos pedidos deja esa búsqueda por
 * rango en lo que ocupa el periodo, por grande que sea el historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX ventas_pedidos_entregados_index ON ventas.pedidos (taller_id, entregado_at) '
            ."WHERE estado = 'entregado_en_taller' AND deleted_at IS NULL"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ventas.ventas_pedidos_entregados_index');
    }
};
