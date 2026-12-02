<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sin pasarela de pagos, un taller que quiere otro plan lo solicita y el
 * equipo de Crokis confirma el pago a mano. La solicitud es una suscripción
 * que todavía no es la vigente (`vigente = false`, estado `pendiente`); estas
 * columnas la distinguen del historial y guardan cómo terminó:
 *
 *  - `solicitud_estado`: abierta (espera el pago), activada (pasó a ser la
 *    vigente), rechazada (la rechazó el equipo) o cancelada (la retiró el taller);
 *    nulo en las suscripciones que no nacieron de una solicitud;
 *  - `solicitada_at` y `solicitada_por_id`: cuándo y quién del taller la pidió;
 *  - `solicitud_motivo`: por qué la rechazó el equipo;
 *  - `solicitud_resuelta_at`: cuándo dejó de estar abierta.
 *
 * Un taller no puede tener dos solicitudes abiertas a la vez, y una abierta
 * nunca es la vigente. Aditiva: las filas que ya existen quedan sin solicitud.
 */
return new class extends Migration
{
    private const TABLA = 'plataforma.suscripciones';

    public function up(): void
    {
        Schema::table(self::TABLA, function (Blueprint $table) {
            $table->timestampTz('solicitada_at')->nullable();
            $table->foreignId('solicitada_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->string('solicitud_estado', 10)->nullable();
            $table->string('solicitud_motivo', 200)->nullable();
            $table->timestampTz('solicitud_resuelta_at')->nullable();
        });

        Esquema::valoresPermitidos(self::TABLA, 'solicitud_estado', ['abierta', 'activada', 'rechazada', 'cancelada']);
        Esquema::restriccion(self::TABLA, 'plataforma_suscripciones_solicitud_con_fecha', 'solicitud_estado IS NULL OR solicitada_at IS NOT NULL');
        Esquema::restriccion(self::TABLA, 'plataforma_suscripciones_solicitud_abierta_no_vigente', "solicitud_estado IS DISTINCT FROM 'abierta' OR NOT vigente");

        DB::statement("CREATE UNIQUE INDEX plataforma_suscripciones_una_solicitud_abierta ON plataforma.suscripciones (taller_id) WHERE solicitud_estado = 'abierta'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS plataforma.plataforma_suscripciones_una_solicitud_abierta');
        DB::statement('ALTER TABLE plataforma.suscripciones DROP CONSTRAINT IF EXISTS plataforma_suscripciones_solicitud_abierta_no_vigente');
        DB::statement('ALTER TABLE plataforma.suscripciones DROP CONSTRAINT IF EXISTS plataforma_suscripciones_solicitud_con_fecha');
        DB::statement('ALTER TABLE plataforma.suscripciones DROP CONSTRAINT IF EXISTS plataforma_suscripciones_solicitud_estado_valores');

        Schema::table(self::TABLA, function (Blueprint $table) {
            $table->dropConstrainedForeignId('solicitada_por_id');
            $table->dropColumn(['solicitada_at', 'solicitud_estado', 'solicitud_motivo', 'solicitud_resuelta_at']);
        });
    }
};
