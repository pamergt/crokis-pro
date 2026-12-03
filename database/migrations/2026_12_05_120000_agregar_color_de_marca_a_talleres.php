<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El color de la marca de cada taller: el acento con que se pinta su workspace
 * (botones, enlaces, pestañas activas, barras). Siete caracteres, `#RRGGBB`.
 * Nulo = el color de Crokis, que es el aspecto de siempre.
 *
 * Aditiva: los talleres que ya existen quedan sin color de marca.
 */
return new class extends Migration
{
    private const TABLA = 'plataforma.talleres';

    private const RESTRICCION = 'plataforma_talleres_color_marca_formato';

    public function up(): void
    {
        Schema::table(self::TABLA, function (Blueprint $table) {
            $table->string('color_marca', 7)->nullable()->after('logo_ruta');
        });

        Esquema::restriccion(self::TABLA, self::RESTRICCION, "color_marca ~ '^#[0-9A-Fa-f]{6}$'");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE '.Esquema::tabla(self::TABLA).' DROP CONSTRAINT IF EXISTS '.self::RESTRICCION);

        Schema::table(self::TABLA, function (Blueprint $table) {
            $table->dropColumn('color_marca');
        });
    }
};
