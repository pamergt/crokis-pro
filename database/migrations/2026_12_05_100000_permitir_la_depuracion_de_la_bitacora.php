<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La bitácora sigue siendo de solo inserción, con una sola salida: la depuración de lo que pasó
 * el plazo de retención (ver `Esquema::funcionDeSoloInsercion()`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Esquema::funcionDeSoloInsercion();
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION auditoria.impedir_modificacion() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'La tabla %.% es de solo inserción', TG_TABLE_SCHEMA, TG_TABLE_NAME
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$
            SQL);
    }
};
