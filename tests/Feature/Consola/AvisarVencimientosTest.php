<?php

namespace Tests\Feature\Consola;

use App\Models\Comunicacion\Notificacion;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Pedidos\PruebaDePedidos;
use Tests\TestCase;

/**
 * `crokis:avisar-vencimientos`: lo que imprime, sus opciones y que quede
 * programado cada mañana de Guatemala. Las reglas de los avisos están en
 * Pedidos/AvisosDeVencimientoTest.
 */
class AvisarVencimientosTest extends TestCase
{
    use PruebaDePedidos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedidos();
        // 08:00 en Guatemala del 10 de diciembre.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 08:00:00', 'America/Guatemala'));
        Notification::fake();
    }

    public function test_imprime_el_resumen_y_termina_bien(): void
    {
        $this->pedido(['fecha_entrega' => '2026-12-12']);
        $this->pedido(['fecha_entrega' => '2026-12-08']);
        $this->pedido(['fecha_entrega' => '2026-12-09']);

        $this->artisan('crokis:avisar-vencimientos')
            ->expectsOutputToContain('1 taller, 3 avisos de vencimiento, 6 de atraso.')
            ->assertSuccessful();
    }

    public function test_sin_pedidos_por_avisar_igual_termina_bien(): void
    {
        $this->artisan('crokis:avisar-vencimientos')
            ->expectsOutputToContain('1 taller, 0 avisos de vencimiento, 0 de atraso.')
            ->assertSuccessful();
    }

    public function test_correrlo_dos_veces_no_duplica_los_avisos(): void
    {
        $this->pedido(['fecha_entrega' => '2026-12-12']);

        $this->artisan('crokis:avisar-vencimientos')->assertSuccessful();
        $this->artisan('crokis:avisar-vencimientos')
            ->expectsOutputToContain('1 taller, 0 avisos de vencimiento, 0 de atraso.')
            ->assertSuccessful();

        $this->assertSame(3, Notificacion::query()->count());
    }

    public function test_con_fecha_procesa_ese_dia_y_no_hoy(): void
    {
        $this->pedido(['fecha_entrega' => '2026-12-12']);
        $this->pedido(['fecha_entrega' => '2026-12-20']);

        $this->artisan('crokis:avisar-vencimientos', ['--fecha' => '2026-12-18'])
            ->expectsOutputToContain('1 taller, 3 avisos de vencimiento, 3 de atraso.')
            ->assertSuccessful();

        $titulos = Notificacion::query()->where('usuario_id', $this->dueno->getKey())->orderBy('tipo')->pluck('titulo')->all();
        $this->assertStringContainsString('venció el 12/12/2026', $titulos[0]);
        $this->assertStringContainsString('Lleva 6 días de atraso', $titulos[0]);
        $this->assertStringContainsString('se entrega el 20/12/2026', $titulos[1]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function fechasInvalidas(): array
    {
        return [
            'texto' => ['mañana'],
            'día que no existe' => ['2026-02-31'],
            'otro formato' => ['10/12/2026'],
            'con hora' => ['2026-12-10 08:00'],
        ];
    }

    #[DataProvider('fechasInvalidas')]
    public function test_una_fecha_invalida_se_rechaza_sin_avisar(string $fecha): void
    {
        $this->pedido(['fecha_entrega' => '2026-12-12']);

        $this->artisan('crokis:avisar-vencimientos', ['--fecha' => $fecha])
            ->expectsOutputToContain('La fecha tiene que ser un día válido con el formato AAAA-MM-DD.')
            ->assertExitCode(2);

        $this->assertSame(0, Notificacion::query()->count());
    }

    public function test_con_taller_procesa_solo_ese_taller(): void
    {
        $otro = $this->crearTaller()->refresh();
        [$clienteOtro] = $this->clienteYServicio($otro, 'Cliente de otro taller');
        $this->pedido(['fecha_entrega' => '2026-12-12']);
        $this->pedido(['taller' => $otro, 'cliente' => $clienteOtro, 'fecha_entrega' => '2026-12-12']);

        $this->artisan('crokis:avisar-vencimientos', ['--taller' => $otro->uuid])
            ->expectsOutputToContain('1 taller, 1 aviso de vencimiento, 0 de atraso.')
            ->assertSuccessful();

        $this->assertSame([$otro->getKey()], Notificacion::query()->distinct()->pluck('taller_id')->all());
    }

    public function test_un_taller_que_no_existe_o_no_esta_activo_da_error(): void
    {
        $suspendido = $this->crearTaller(['estado' => 'suspendido', 'suspendido_at' => now()])->refresh();

        foreach (['0199a4f6-2d1c-7e3b-8a45-9c0b1d2e3f40', $suspendido->uuid] as $uuid) {
            $this->artisan('crokis:avisar-vencimientos', ['--taller' => $uuid])
                ->expectsOutputToContain('No hay un taller activo con ese uuid.')
                ->assertFailed();
        }
    }

    public function test_un_taller_que_no_es_un_uuid_se_rechaza(): void
    {
        $this->artisan('crokis:avisar-vencimientos', ['--taller' => '12'])
            ->expectsOutputToContain('El taller se indica con su uuid.')
            ->assertExitCode(2);
    }

    public function test_un_taller_que_falla_se_avisa_en_pantalla_y_termina_bien(): void
    {
        $this->crearTaller(['zona_horaria' => 'Marte/Olimpo']);
        $this->pedido(['fecha_entrega' => '2026-12-12']);

        $this->artisan('crokis:avisar-vencimientos')
            ->expectsOutputToContain('2 talleres, 3 avisos de vencimiento, 0 de atraso.')
            ->expectsOutputToContain('1 taller no se pudo revisar; el error quedó en el registro.')
            ->assertSuccessful();
    }

    public function test_queda_programado_una_vez_al_dia_en_la_manana_de_guatemala(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $eventos = collect(app(Schedule::class)->events())
            ->filter(fn ($evento): bool => str_contains((string) $evento->command, 'crokis:avisar-vencimientos'));

        $this->assertCount(1, $eventos);
        $evento = $eventos->first();
        $this->assertSame('0 7 * * *', $evento->expression);
        $this->assertSame('America/Guatemala', (string) $evento->timezone);
        $this->assertTrue($evento->withoutOverlapping);
        $this->assertTrue($evento->onOneServer);
    }
}
