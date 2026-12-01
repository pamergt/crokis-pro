<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;

/**
 * Esquemas de dominio. `public` conserva solo la infraestructura del
 * framework (migraciones, caché, colas y sesiones HTTP).
 */
return new class extends Migration
{
    public function up(): void
    {
        Esquema::crearEsquemas();
    }

    public function down(): void
    {
        Esquema::eliminarEsquemas();
    }
};
