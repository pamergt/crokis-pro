<?php

namespace Tests\Feature\Taller;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Livewire\Taller\Configuracion\Plan as SeccionPlan;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\MetodoPago;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Configuración → Plan y facturación: todo lo que muestra sale de la base
 * y es solo del taller actual.
 */
class ConfiguracionPlanTest extends TestCase
{
    private const AYUDA_DEL_PAGO = 'title="El pago se confirma con el equipo de Crokis después de tu solicitud"';

    private const SIN_DESCARGA = 'title="Todavía no se pueden descargar las facturas. Pedila desde Ayuda."';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-18 10:00:00');
    }

    public function test_un_plan_de_pago_muestra_precio_renovacion_tarjeta_y_facturas(): void
    {
        $taller = $this->crearTaller(plan: $this->planPro());
        $this->suscribirAlPlanPro($taller);
        $this->crearMiembro($taller, ClaveRol::Ventas);
        $this->crearPedido($taller);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(SeccionPlan::class)
            ->assertSeeInOrder(['Crokis Pro · Taller', 'Activo', 'Pedidos y usuarios ilimitados, producción, inventario y reportes. Se renueva el 1 de octubre de 2026.'])
            ->assertSeeInOrder(['Q 349', 'por mes, más IVA'])
            ->assertSeeInOrder(['Pedidos este mes', '1 · ilimitados', 'Usuarios', '2 · ilimitados', 'Máquinas registradas', '0 · ilimitadas'])
            ->assertSeeInOrder(['Cambiar de plan', 'Cancelar suscripción'])
            ->assertSeeInOrder(['Visa •••• 4242', 'Vence 09/28 · Paolo López', 'Principal'])
            ->assertSee('No podés quitar tu única tarjeta')
            ->assertSeeInOrder(['1 sep 2026', 'Crokis Pro · Taller — septiembre', 'Q 390.88', 'Pagada', '1 ago 2026', 'Pendiente'])
            ->assertDontSee('Sin facturas todavía');
    }

    public function test_el_plan_gratis_muestra_el_uso_contra_sus_limites_y_los_estados_vacios(): void
    {
        $taller = $this->crearTaller(plan: $this->planGratis());
        $otro = $this->crearTaller();
        $this->crearMiembro($taller, ClaveRol::Ventas);
        $this->crearMiembro($taller, ClaveRol::Operario, EstadoMembresia::Desactivado);

        // Cuentan los pedidos de este mes que no son borrador ni están eliminados; nunca los de otro taller.
        $this->crearPedido($taller);
        $this->crearPedido($taller, ['estado' => 'borrador']);
        $this->crearPedido($taller, ['created_at' => '2026-08-31 23:00:00']);
        $this->crearPedido($taller, ['deleted_at' => now()]);
        $this->crearPedido($otro);

        // Cuentan las máquinas (no las filas), sin las eliminadas.
        $this->crearMaquinas($taller, 2);
        $this->crearMaquinas($taller, 1);
        $this->crearMaquinas($taller, 4, ['deleted_at' => now()]);
        $this->crearMaquinas($otro, 5);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        Livewire::test(SeccionPlan::class)
            ->assertSeeInOrder(['Plan gratis', 'Activo', 'Hasta 20 pedidos por mes y 2 usuarios. Sin costo mientras no lo pasés.'])
            ->assertSeeInOrder(['Q 0', 'por mes'])
            ->assertSeeInOrder(['Pedidos este mes', '1 de 20', 'Usuarios', '2 de 2', 'Máquinas', '3 de 3'])
            ->assertSeeHtml('style="width: 5%"')
            ->assertSeeHtml('style="width: 100%"')
            ->assertSee('Ver planes de pago')
            ->assertDontSee('Cancelar suscripción')
            ->assertSee('Todavía no hay tarjeta guardada.')
            ->assertSee('Sin facturas todavía')
            ->assertSee('Estás en el plan gratis, así que no hay nada que cobrar.');
    }

    public function test_no_muestra_tarjetas_ni_facturas_de_otro_taller(): void
    {
        $propio = $this->crearTaller(plan: $this->planGratis());
        $ajeno = $this->crearTaller(plan: $this->planPro());
        $this->suscribirAlPlanPro($ajeno);

        $this->trabajarEn($propio, $this->duenoDe($propio));

        Livewire::test(SeccionPlan::class)
            ->assertDontSee('4242')
            ->assertDontSee('Q 390.88')
            ->assertSee('Sin facturas todavía');
    }

    public function test_cambiar_de_plan_y_cancelar_estan_activos_y_las_tarjetas_y_descargas_siguen_deshabilitadas(): void
    {
        $taller = $this->crearTaller(plan: $this->planPro());
        $this->suscribirAlPlanPro($taller);

        $this->trabajarEn($taller, $this->duenoDe($taller));

        $html = Livewire::test(SeccionPlan::class)->html();

        // «Cambiar de plan» y «Cancelar suscripción» abren la ventana; no tienen nada deshabilitado.
        $this->assertSame(1, substr_count($html, 'wire:click="abrirCambio"'));
        $this->assertSame(1, substr_count($html, 'wire:click="abrirCambio(true)"'));

        // «Agregar tarjeta» explica el flujo real; cada «Descargar» dice por qué no se puede todavía.
        $this->assertSame(1, substr_count($html, self::AYUDA_DEL_PAGO));
        $this->assertSame(2, substr_count($html, self::SIN_DESCARGA));
        $this->assertStringNotContainsString('pasarela', $html);

        // Todo botón sin acción de Livewire (tarjetas y descargas) está deshabilitado.
        preg_match_all('/<button\b[^>]*>/', $html, $botones);
        $sinAccion = array_filter($botones[0], static fn (string $boton): bool => ! str_contains($boton, 'wire:click'));
        $this->assertNotEmpty($sinAccion);
        foreach ($sinAccion as $boton) {
            $this->assertMatchesRegularExpression('/\sdisabled(?=[\s>=])/', $boton, $boton);
        }
    }

    // --- Ayudas -------------------------------------------------------------

    /**
     * Como en una petición real, el taller llega leído de la base, con sus valores por defecto.
     */
    protected function crearTaller(array $atributos = [], ?Plan $plan = null): Taller
    {
        return parent::crearTaller($atributos, $plan)->refresh();
    }

    private function planGratis(): Plan
    {
        return Plan::query()->firstOrCreate(['clave' => 'gratis'], [
            'nombre' => 'Gratis', 'limite_usuarios' => 2, 'limite_pedidos_mes' => 20, 'limite_maquinas' => 3,
        ]);
    }

    private function planPro(): Plan
    {
        return Plan::query()->firstOrCreate(['clave' => 'pro'], [
            'nombre' => 'Crokis Pro · Taller', 'precio_mensual_centavos' => 34_900, 'precio_anual_centavos' => 349_000,
        ]);
    }

    /**
     * Suscripción mensual con una tarjeta y dos facturas, como la del taller de demostración.
     */
    private function suscribirAlPlanPro(Taller $taller): void
    {
        $taller->suscripcionVigente()->update(['ciclo' => 'mensual', 'monto_centavos' => 34_900, 'proximo_cobro_el' => '2026-10-01']);

        MetodoPago::query()->create([
            'taller_id' => $taller->id, 'marca' => 'visa', 'ultimos4' => '4242', 'mes_vence' => 9, 'anio_vence' => 2028,
            'nombre_titular' => 'Paolo López', 'principal' => true,
        ]);

        foreach (['2026-09-01' => ['septiembre', 'pagada'], '2026-08-01' => ['agosto', 'pendiente']] as $fecha => [$mes, $estado]) {
            Factura::query()->create([
                'taller_id' => $taller->id, 'fecha' => $fecha, 'concepto' => "Crokis Pro · Taller — {$mes}",
                'subtotal_centavos' => 34_900, 'iva_centavos' => 4_188, 'total_centavos' => 39_088, 'estado' => $estado,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function crearPedido(Taller $taller, array $atributos = []): void
    {
        $clienteId = DB::table('ventas.clientes')->insertGetId(['taller_id' => $taller->id, 'nombre' => 'Cliente de prueba', 'telefono' => '2222 2222']);

        DB::table('ventas.pedidos')->insert([
            'taller_id' => $taller->id,
            'cliente_id' => $clienteId,
            'numero' => 1001 + DB::table('ventas.pedidos')->where('taller_id', $taller->id)->count(),
            'fecha_entrega' => '2026-09-30',
            'estado' => 'recibido',
            'created_at' => now(),
            ...$atributos,
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function crearMaquinas(Taller $taller, int $cantidad, array $atributos = []): void
    {
        DB::table('catalogo.tecnicas')->insertOrIgnore(['clave' => 'serigrafia', 'nombre' => 'Serigrafía']);

        DB::table('produccion.maquinas')->insert([
            'taller_id' => $taller->id,
            'tecnica_id' => DB::table('catalogo.tecnicas')->where('clave', 'serigrafia')->value('id'),
            'nombre' => 'Pulpo de serigrafía',
            'tipo' => 'Pulpo manual',
            'cantidad' => $cantidad,
            ...$atributos,
        ]);
    }
}
