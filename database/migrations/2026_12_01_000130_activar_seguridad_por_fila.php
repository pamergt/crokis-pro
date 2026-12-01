<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;

/**
 * Row-Level Security: segunda barrera de aislamiento entre talleres.
 *
 * El scope global de Eloquent filtra por `taller_id`; estas políticas hacen
 * lo mismo dentro de PostgreSQL, de modo que una consulta que olvide el
 * scope tampoco puede leer ni escribir filas de otro taller.
 *
 * Importante: el rol de base de datos de la aplicación no debe ser
 * superusuario ni tener BYPASSRLS, porque esos roles se saltan las políticas.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Esquema::TABLAS_POR_TALLER as $tabla) {
            Esquema::protegerPorTaller($tabla);
        }
    }

    public function down(): void
    {
        foreach (Esquema::TABLAS_POR_TALLER as $tabla) {
            Esquema::desprotegerPorTaller($tabla);
        }
    }
};
