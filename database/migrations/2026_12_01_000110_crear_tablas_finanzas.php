<?php

use App\Support\BaseDatos\Esquema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * finanzas: cobros de pedidos (anticipos, saldos, abonos) y gastos básicos.
 * Todo monto se guarda como entero en centavos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finanzas.pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->foreignId('pedido_id')->constrained('ventas.pedidos')->restrictOnDelete();
            $table->string('tipo', 10);
            $table->unsignedBigInteger('monto_centavos');
            $table->date('fecha');
            $table->string('forma', 15)->default('transferencia');
            $table->string('referencia', 120)->nullable();
            $table->string('concepto', 80);
            $table->foreignId('registrado_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            // Un cobro no se borra: se anula y queda el rastro.
            $table->timestampTz('anulado_at')->nullable();
            $table->string('motivo_anulacion', 255)->nullable();
            $table->timestampsTz();

            $table->index(['taller_id', 'fecha']);
            $table->index('pedido_id');
        });
        Esquema::valoresPermitidos('finanzas.pagos', 'tipo', ['anticipo', 'saldo', 'parcial']);
        Esquema::valoresPermitidos('finanzas.pagos', 'forma', ['efectivo', 'transferencia', 'cheque', 'tarjeta']);
        Esquema::restriccion('finanzas.pagos', 'finanzas_pagos_monto_valido', 'monto_centavos > 0');

        Schema::create('finanzas.gastos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('plataforma.talleres')->cascadeOnDelete();
            $table->string('concepto', 160);
            $table->string('categoria', 40)->nullable();
            $table->unsignedBigInteger('monto_centavos');
            $table->date('fecha');
            $table->string('proveedor', 120)->nullable();
            $table->string('nota', 255)->nullable();
            $table->foreignId('registrado_por_id')->nullable()->constrained('seguridad.usuarios')->nullOnDelete();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['taller_id', 'fecha']);
        });
        Esquema::restriccion('finanzas.gastos', 'finanzas_gastos_monto_valido', 'monto_centavos > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('finanzas.gastos');
        Schema::dropIfExists('finanzas.pagos');
    }
};
