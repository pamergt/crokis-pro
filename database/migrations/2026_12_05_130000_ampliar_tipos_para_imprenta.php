<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lo que una imprenta necesita y una personalización textil no: el insumo «papel y cartulina» en el
 * inventario y el tipo de producto «material impreso» en el catálogo (sin tallas).
 *
 * Los valores van copiados a propósito (una migración no cambia con el código): son los de
 * `App\Enums\CategoriaDeInsumo` y `App\Enums\TipoProducto`.
 */
return new class extends Migration
{
    private const INSUMOS_ANTES = ['prendas', 'tintas', 'hilos', 'films_transfers', 'vinil', 'consumibles'];

    private const PRODUCTOS_ANTES = ['playera', 'polo', 'sudadero', 'overol', 'gorra', 'delantal', 'bolsa_manta', 'toalla', 'taza', 'llavero', 'otro'];

    public function up(): void
    {
        $this->reemplazar('inventario.insumos', 'categoria', [...self::INSUMOS_ANTES, 'papel']);
        $this->reemplazar('catalogo.servicios', 'tipo_producto', [...self::PRODUCTOS_ANTES, 'impreso']);
    }

    public function down(): void
    {
        DB::statement("SELECT set_config('app.ambito', 'plataforma', true)");
        DB::table('inventario.insumos')->where('categoria', 'papel')->update(['categoria' => 'consumibles']);
        DB::table('catalogo.servicios')->where('tipo_producto', 'impreso')->update(['tipo_producto' => 'otro']);

        $this->reemplazar('inventario.insumos', 'categoria', self::INSUMOS_ANTES);
        $this->reemplazar('catalogo.servicios', 'tipo_producto', self::PRODUCTOS_ANTES);
    }

    /**
     * @param  list<string>  $valores
     */
    private function reemplazar(string $tabla, string $columna, array $valores): void
    {
        $nombre = str_replace('.', '_', $tabla).'_'.$columna.'_valores';

        DB::statement(sprintf('ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s', $tabla, $nombre));
        Esquema::valoresPermitidos($tabla, $columna, $valores);
    }
};
