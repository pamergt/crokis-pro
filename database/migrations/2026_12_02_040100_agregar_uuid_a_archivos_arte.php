<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los archivos de arte se descargan por URL: el `id` numérico no sale del
 * servidor. Las filas que ya existen reciben su uuid al agregar la columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas.archivos_arte', function (Blueprint $table) {
            $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
        });
    }

    public function down(): void
    {
        Schema::table('ventas.archivos_arte', function (Blueprint $table) {
            $table->dropColumn('uuid');
        });
    }
};
