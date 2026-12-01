<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoSuscripcion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Factura;
use App\Services\Plataforma\Planes\GestorDeSuscripciones;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class GestorDeSuscripcionesTest extends PruebaDePlanes
{
    private function gestor(): GestorDeSuscripciones
    {
        return app(GestorDeSuscripciones::class);
    }

    private function errorDe(callable $accion, string $campo): string
    {
        try {
            $accion();
        } catch (ValidationException $excepcion) {
            return $excepcion->errors()[$campo][0] ?? $this->fail("No hubo error en «{$campo}»: ".json_encode($excepcion->errors()));
        }

        $this->fail('Se esperaba una ValidationException.');
    }

    public function test_cancelar_deja_la_suscripcion_cancelada_sin_proximo_cobro_y_con_bitacora(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->pro(), suscripcion: ['proximo_cobro_el' => today()->addMonth()]);
        $suscripcion = $taller->suscripcionVigente()->firstOrFail();
        $admin = $this->crearInterno();

        $this->gestor()->cancelar($suscripcion, $admin);

        $suscripcion->refresh();
        $this->assertSame(EstadoSuscripcion::Cancelada, $suscripcion->estado);
        $this->assertNotNull($suscripcion->cancelada_at);
        $this->assertNull($suscripcion->proximo_cobro_el);
        $this->assertTrue($suscripcion->vigente);

        $registro = RegistroAuditoria::query()->where('evento', 'plan.suscripcion_cancelada')->sole();
        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame($admin->id, $registro->usuario_id);
    }

    public function test_no_se_cancela_dos_veces(): void
    {
        $suscripcion = $this->tallerCon('Mono Branding', $this->pro(), EstadoSuscripcion::Cancelada)->suscripcionVigente()->firstOrFail();

        $this->assertSame('Esa suscripción ya está cancelada.', $this->errorDe(fn () => $this->gestor()->cancelar($suscripcion, $this->crearInterno()), 'suscripcion'));
    }

    public function test_marcar_pagada_deja_al_dia_avanza_el_cobro_y_salda_las_facturas(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10'));
        $taller = $this->tallerCon('Uniformes del Sur', $this->pro(), EstadoSuscripcion::Pendiente, ['proximo_cobro_el' => '2026-12-01']);
        $suscripcion = $taller->suscripcionVigente()->firstOrFail();
        $factura = Factura::query()->create([
            'taller_id' => $taller->id, 'suscripcion_id' => $suscripcion->id, 'fecha' => '2026-12-01', 'concepto' => 'Crokis Pro — diciembre',
            'subtotal_centavos' => 34_900, 'iva_centavos' => 4_188, 'total_centavos' => 39_088, 'estado' => 'pendiente',
        ]);

        $this->gestor()->marcarPagada($suscripcion, $this->crearInterno());

        $suscripcion->refresh();
        $this->assertSame(EstadoSuscripcion::AlDia, $suscripcion->estado);
        // Un ciclo después del cobro que venció, no desde el día en que pagó.
        $this->assertSame('2027-01-01', $suscripcion->proximo_cobro_el->toDateString());
        $this->assertSame('pagada', $factura->refresh()->estado);
        $this->assertNotNull($factura->pagada_at);
        $this->assertSame(1, RegistroAuditoria::query()->where('evento', 'plan.suscripcion_pagada')->count());
    }

    public function test_si_el_cobro_venció_hace_mas_de_un_ciclo_el_siguiente_cuenta_desde_hoy(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10'));
        $suscripcion = $this->tallerCon('Estampados Zacapa', $this->pro(), EstadoSuscripcion::Pendiente, ['proximo_cobro_el' => '2026-09-01'])->suscripcionVigente()->firstOrFail();

        $this->gestor()->marcarPagada($suscripcion, $this->crearInterno());

        $this->assertSame('2027-01-10', $suscripcion->refresh()->proximo_cobro_el->toDateString());
    }

    public function test_en_el_ciclo_anual_el_siguiente_cobro_es_un_ano_despues(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10'));
        $suscripcion = $this->tallerCon('Serigrafía El Quetzal', $this->pro(), EstadoSuscripcion::Pendiente, ['ciclo' => 'anual', 'proximo_cobro_el' => '2026-12-05'])->suscripcionVigente()->firstOrFail();

        $this->gestor()->marcarPagada($suscripcion, $this->crearInterno());

        $this->assertSame('2027-12-05', $suscripcion->refresh()->proximo_cobro_el->toDateString());
    }

    public function test_solo_se_marca_pagada_una_suscripcion_con_el_pago_pendiente(): void
    {
        foreach ([EstadoSuscripcion::AlDia, EstadoSuscripcion::Prueba, EstadoSuscripcion::Cancelada] as $i => $estado) {
            $suscripcion = $this->tallerCon("Taller {$i}", $this->pro(), $estado)->suscripcionVigente()->firstOrFail();

            $this->assertStringContainsString('pago pendiente', $this->errorDe(fn () => $this->gestor()->marcarPagada($suscripcion, $this->crearInterno()), 'suscripcion'));
            $this->assertSame($estado, $suscripcion->refresh()->estado);
        }
    }

    public function test_una_suscripcion_anterior_es_historial_y_no_se_toca(): void
    {
        $suscripcion = $this->tallerCon('Mono Branding', $this->pro(), EstadoSuscripcion::Pendiente)->suscripcionVigente()->firstOrFail();
        $suscripcion->forceFill(['vigente' => false])->save();

        $this->assertSame('Esa suscripción ya no es la vigente del taller.', $this->errorDe(fn () => $this->gestor()->marcarPagada($suscripcion, $this->crearInterno()), 'suscripcion'));
        $this->assertSame('Esa suscripción ya no es la vigente del taller.', $this->errorDe(fn () => $this->gestor()->cancelar($suscripcion, $this->crearInterno()), 'suscripcion'));
    }
}
