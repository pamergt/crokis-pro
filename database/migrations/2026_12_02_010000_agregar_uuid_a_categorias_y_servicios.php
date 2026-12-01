<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las categorías y los servicios del catálogo se abren por URL
 * (`/catalogo/servicios/{uuid}`): el `id` numérico no sale del servidor.
 * Las filas que ya existen reciben su uuid al agregar la columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['catalogo.categorias', 'catalogo.servicios'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->uuid('uuid')->default(DB::raw('gen_random_uuid()'))->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['catalogo.categorias', 'catalogo.servicios'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropColumn('uuid');
            });
        }
    }
};
