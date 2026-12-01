<?php

namespace Tests\Feature\AdminPlanes;

use App\Enums\EstadoSuscripcion;
use App\Models\Auditoria\RegistroAuditoria;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Services\Plataforma\Planes\CambioDePlan;
use App\Services\Plataforma\Planes\OfertaDePlanes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CambioDePlanTest extends PruebaDePlanes
{
    private function cambiar(Taller $taller, string $clave, string $ciclo)
    {
        $plan = ['gratis' => fn () => $this->gratis(), 'pro' => fn () => $this->pro(), 'multi' => fn () => $this->multi()][$clave]();

        return app(CambioDePlan::class)->cambiar($taller, $plan, $ciclo, $this->crearInterno());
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

    public function test_cambiar_el_plan_cierra_la_suscripcion_vigente_y_abre_otra(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $taller = $this->tallerCon('Mono Branding', $this->gratis());
        $anterior = $taller->suscripcionVigente()->firstOrFail();

        $nueva = $this->cambiar($taller, 'pro', 'mensual');

        $this->assertFalse($anterior->refresh()->vigente);
        $this->assertSame(EstadoSuscripcion::AlDia, $anterior->estado);
        $this->assertTrue($nueva->vigente);
        $this->assertSame($this->pro()->id, $nueva->plan_id);
        $this->assertSame('mensual', $nueva->ciclo);
        $this->assertSame(EstadoSuscripcion::AlDia, $nueva->estado);
        $this->assertSame(34_900, $nueva->monto_centavos);
        $this->assertSame('2026-12-01', $nueva->inicia_el->toDateString());
        $this->assertSame('2027-01-01', $nueva->proximo_cobro_el->toDateString());
        $this->assertSame(2, Suscripcion::query()->where('taller_id', $taller->id)->count());
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->id)->vigentes()->count());
    }

    public function test_el_ciclo_anual_cobra_el_ano_completo(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));

        $nueva = $this->cambiar($this->tallerCon('Mono Branding'), 'pro', 'anual');

        $this->assertSame(349_000, $nueva->monto_centavos);
        $this->assertSame('2027-12-01', $nueva->proximo_cobro_el->toDateString());
    }

    public function test_la_prueba_dura_treinta_dias_y_cobra_el_precio_mensual_al_terminar(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));

        $nueva = $this->cambiar($this->tallerCon('Bordados Xela'), 'pro', 'prueba');

        $this->assertSame(EstadoSuscripcion::Prueba, $nueva->estado);
        $this->assertSame(34_900, $nueva->monto_centavos);
        $this->assertSame('2026-12-31', $nueva->prueba_termina_el->toDateString());
        $this->assertSame('2026-12-31', $nueva->proximo_cobro_el->toDateString());
    }

    public function test_sin_cobro_en_un_plan_de_pago_es_una_cortesia_y_volver_al_gratis_no_cobra(): void
    {
        $taller = $this->tallerCon('Mono Branding');

        $cortesia = $this->cambiar($taller, 'pro', 'sin_cobro');
        $this->assertSame(0, $cortesia->monto_centavos);
        $this->assertNull($cortesia->proximo_cobro_el);

        $gratis = $this->cambiar($taller, 'gratis', 'sin_cobro');
        $this->assertSame(0, $gratis->monto_centavos);
        $this->assertSame($this->gratis()->id, $gratis->plan_id);
    }

    public function test_un_plan_gratuito_solo_admite_el_ciclo_sin_cobro(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->pro());

        $this->assertSame('Un plan gratuito no cobra: el ciclo es «Sin cobro».', $this->errorDe(fn () => $this->cambiar($taller, 'gratis', 'mensual'), 'ciclo'));
    }

    public function test_el_ciclo_anual_exige_que_el_plan_tenga_precio_anual(): void
    {
        $sinAnual = $this->plan('mensualito', ['nombre' => 'Mensualito', 'precio_mensual_centavos' => 10_000, 'precio_anual_centavos' => 0]);
        $taller = $this->tallerCon('Mono Branding');

        $this->assertSame(
            'Este plan no tiene precio anual: poné uno en el plan o elegí el ciclo mensual.',
            $this->errorDe(fn () => app(CambioDePlan::class)->cambiar($taller, $sinAnual, 'anual', $this->crearInterno()), 'ciclo'),
        );
    }

    public function test_un_ciclo_que_no_existe_se_rechaza_y_no_cambia_nada(): void
    {
        $taller = $this->tallerCon('Mono Branding');
        $antes = $taller->suscripcionVigente()->firstOrFail();

        $this->errorDe(fn () => $this->cambiar($taller, 'pro', 'trimestral'), 'ciclo');

        $this->assertTrue($antes->refresh()->vigente);
        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->id)->count());
    }

    public function test_un_plan_oculto_se_puede_asignar_desde_el_panel(): void
    {
        $nueva = $this->cambiar($this->tallerCon('Mono Branding'), 'multi', 'mensual');

        $this->assertFalse($this->multi()->visible);
        $this->assertSame($this->multi()->id, $nueva->plan_id);
    }

    public function test_no_se_asigna_un_plan_eliminado(): void
    {
        $taller = $this->tallerCon('Mono Branding');
        $multi = $this->multi();
        $multi->delete();

        $this->assertSame('Ese plan ya no existe.', $this->errorDe(fn () => app(CambioDePlan::class)->cambiar($taller, $multi, 'mensual', $this->crearInterno()), 'plan'));
    }

    public function test_quedarse_en_el_mismo_plan_y_ciclo_no_es_un_cambio_pero_si_lo_es_reactivar_una_cancelada(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->pro());

        $this->assertSame('El taller ya tiene ese plan con ese ciclo de cobro.', $this->errorDe(fn () => $this->cambiar($taller, 'pro', 'mensual'), 'plan'));

        // Cambiar solo el ciclo sí.
        $this->assertSame('anual', $this->cambiar($taller, 'pro', 'anual')->ciclo);

        // Una cancelada se reactiva con el mismo plan.
        $taller->suscripcionVigente()->firstOrFail()->forceFill(['estado' => EstadoSuscripcion::Cancelada])->save();
        $this->assertSame(EstadoSuscripcion::AlDia, $this->cambiar($taller, 'pro', 'anual')->estado);
    }

    public function test_con_la_oferta_solo_gratis_no_se_asignan_planes_de_pago(): void
    {
        $taller = $this->tallerCon('Mono Branding');
        $this->pro();
        $this->soloGratis();

        $this->assertSame('Con la oferta «Solo Gratis» no se asignan planes de pago.', $this->errorDe(fn () => $this->cambiar($taller, 'pro', 'mensual'), 'plan'));
        // El gratuito sigue disponible.
        $this->assertSame($this->gratis()->id, $this->cambiar($this->tallerCon('Otro taller', $this->pro()), 'gratis', 'sin_cobro')->plan_id);
        $this->assertSame(OfertaDePlanes::SOLO_GRATIS, app(OfertaDePlanes::class)->actual());
    }

    public function test_un_taller_sin_suscripcion_recibe_su_primera(): void
    {
        $taller = Taller::factory()->create();

        $nueva = $this->cambiar($taller, 'pro', 'mensual');

        $this->assertSame(1, Suscripcion::query()->where('taller_id', $taller->id)->count());
        $this->assertTrue($nueva->vigente);
        $registro = RegistroAuditoria::query()->where('evento', 'plan.suscripcion_cambiada')->sole();
        $this->assertNull($registro->datos['plan_anterior']);
    }

    public function test_deja_su_registro_en_la_bitacora_con_el_taller_y_quien_lo_hizo(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->gratis());
        $admin = $this->crearInterno();
        $this->pro();

        app(CambioDePlan::class)->cambiar($taller, $this->pro(), 'mensual', $admin);

        $registro = RegistroAuditoria::query()->where('evento', 'plan.suscripcion_cambiada')->sole();
        $this->assertSame('plan', $registro->categoria);
        $this->assertSame($taller->id, $registro->taller_id);
        $this->assertSame($admin->id, $registro->usuario_id);
        $this->assertSame('gratis', $registro->datos['plan_anterior']);
        $this->assertSame('pro', $registro->datos['plan_nuevo']);
        $this->assertSame(34_900, $registro->datos['monto_centavos']);
        $this->assertStringContainsString('Mono Branding', $registro->descripcion);
    }

    public function test_si_algo_falla_a_la_mitad_no_queda_nada_a_medias(): void
    {
        $taller = $this->tallerCon('Mono Branding', $this->gratis());
        $anterior = $taller->suscripcionVigente()->firstOrFail();

        // Bloquea la inserción de la suscripción nueva con un evento que revienta.
        Suscripcion::creating(function (): void {
            throw new \RuntimeException('Falla de prueba');
        });

        try {
            $this->cambiar($taller, 'pro', 'mensual');
            $this->fail('Se esperaba la falla.');
        } catch (\RuntimeException) {
            // Esperado.
        } finally {
            Suscripcion::flushEventListeners();
        }

        $this->assertTrue($anterior->refresh()->vigente);
        $this->assertSame(0, RegistroAuditoria::query()->where('evento', 'plan.suscripcion_cambiada')->count());
    }
}
