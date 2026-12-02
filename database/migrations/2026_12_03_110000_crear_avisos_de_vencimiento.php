<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de a quién ya se le avisó de un pedido por vencer o atrasado
 * (`crokis:avisar-vencimientos`). Es lo que vuelve idempotente al comando:
 * la restricción única deja pasar un solo aviso por persona, pedido, tipo,
 * fecha de entrega y recordatorio, aunque el comando corra dos veces, aunque
 * la persona tenga la campana apagada o aunque se depuren sus notificaciones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comunicacion.avisos_de_vencimiento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('seguridad.usuarios')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('ventas.pedidos')->cascadeOnDelete();
            $table->string('tipo', 20);
            // La fecha de entrega con la que se avisó: si el pedido se reprograma, el aviso vuelve a valer.
            $table->date('fecha_entrega');
            // 0 = primer aviso; 1, 2… = recordatorios de un pedido atrasado.
            $table->unsignedSmallInteger('recordatorio')->default(0);
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['usuario_id', 'pedido_id', 'tipo', 'fecha_entrega', 'recordatorio'], 'avisos_vencimiento_clave_unica');
            $table->index('pedido_id');
            $table->index(['taller_id', 'created_at']);
        });

        Esquema::valoresPermitidos('comunicacion.avisos_de_vencimiento', 'tipo', ['por_vencer', 'atrasado']);
        Esquema::protegerPorTaller('comunicacion.avisos_de_vencimiento');
    }

    public function down(): void
    {
        Schema::dropIfExists('comunicacion.avisos_de_vencimiento');
    }
};
