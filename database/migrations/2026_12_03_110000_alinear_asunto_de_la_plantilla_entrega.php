<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El aviso «Pedido próximo a vencer» sale dos días antes de la entrega, pero el
 * asunto sembrado de la plantilla `entrega` decía «Mañana entregás …». Se
 * corrige solo donde nadie lo editó: el que el equipo de Crokis cambió desde
 * Configuración → Correos no se toca (el seeder tampoco lo pisa).
 */
return new class extends Migration
{
    private const ANTES = 'Mañana entregás {pedido}';

    private const DESPUES = 'En dos días entregás {pedido}';

    public function up(): void
    {
        $this->cambiar(self::ANTES, self::DESPUES);
    }

    public function down(): void
    {
        $this->cambiar(self::DESPUES, self::ANTES);
    }

    private function cambiar(string $de, string $a): void
    {
        DB::table('comunicacion.plantillas_correo')
            ->where('clave', 'entrega')
            ->where('asunto', $de)
            ->update(['asunto' => $a, 'updated_at' => now()]);
    }
};
