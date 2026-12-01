<?php

namespace Tests\Feature\Entregas;

use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Models\Logistica\Envio;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\Transportista;
use App\Models\Ventas\Pedido;
use Database\Seeders\DemoEntregasSeeder;

/**
 * Los envíos de ejemplo del prototipo sobre el taller «Mono Branding».
 */
class DemoEntregasSeederTest extends PruebaDeEntregas
{
    private Taller $mono;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mono = $this->crearTaller(['nombre' => 'Mono Branding'])->refresh();
        $this->travelTo('2026-12-01 10:00:00');
    }

    /**
     * @return array<int, array{string, ?string, string}> número del pedido → [fase, guía, transportista]
     */
    private function envios(): array
    {
        $envios = Envio::query()->withoutGlobalScopes()->with(['pedido' => fn ($consulta) => $consulta->withoutGlobalScopes(), 'transportista'])->where('taller_id', $this->mono->getKey())->get();

        return $envios->mapWithKeys(fn (Envio $envio) => [$envio->pedido->numero => [$envio->fase->value, $envio->guia, $envio->transportista->clave]])->sortKeys()->all();
    }

    public function test_siembra_los_envios_del_prototipo_sobre_pedidos_a_domicilio_con_sus_numeros(): void
    {
        $this->seed(DemoEntregasSeeder::class);

        $this->assertSame([
            1030 => ['guia_generada', 'FZ-70518', 'forza'],
            1035 => ['por_empacar', null, 'guatex'],
            1036 => ['por_empacar', null, 'moto'],
            1039 => ['en_transito', 'CE-884120', 'cargo'],
            1041 => ['empacado', null, 'propio'],
        ], $this->envios());

        $pedidos = Pedido::query()->withoutGlobalScopes()->where('taller_id', $this->mono->getKey())->get();
        $this->assertCount(5, $pedidos);
        $this->assertSame(['domicilio'], $pedidos->pluck('forma_entrega')->unique()->all());
        $this->assertSame([EstadoPedido::ListoParaEntregar], $pedidos->pluck('estado')->unique()->all());
        // Los pedidos nuevos siguen después del último número del prototipo.
        $this->assertSame(1042, $this->mono->fresh()->siguiente_numero_pedido);
        // Cada envío con su historial hasta la fase en que quedó.
        $this->assertSame(
            FaseDeEnvio::EnTransito->orden() + 1,
            Envio::query()->withoutGlobalScopes()->where('guia', 'CE-884120')->first()->historial()->withoutGlobalScopes()->count(),
        );
    }

    public function test_es_idempotente(): void
    {
        $this->seed(DemoEntregasSeeder::class);
        $this->seed(DemoEntregasSeeder::class);

        $this->assertCount(5, $this->envios());
        $this->assertSame(5, Pedido::query()->withoutGlobalScopes()->where('taller_id', $this->mono->getKey())->count());
    }

    public function test_usa_el_pedido_a_domicilio_que_ya_existe_y_no_pisa_otro_con_ese_numero(): void
    {
        $domicilio = $this->pedido(['taller' => $this->mono, 'cliente' => 'Cervecería Zona 4']);
        $domicilio->forceFill(['numero' => 1041])->save();
        $enTaller = $this->pedido(['taller' => $this->mono, 'cliente' => 'Maratón Xela', 'forma_entrega' => 'taller']);
        $enTaller->forceFill(['numero' => 1039])->save();

        $this->seed(DemoEntregasSeeder::class);

        $envios = $this->envios();
        $this->assertSame($domicilio->id, Envio::query()->withoutGlobalScopes()->where('taller_id', $this->mono->getKey())->where('transportista_id', $this->envioDeTransportista('propio'))->value('pedido_id'));
        // El 1039 era un pedido que el cliente recoge: el envío nuevo toma el siguiente número libre.
        $this->assertArrayNotHasKey(1039, $envios);
        $this->assertCount(5, $envios);
        $this->assertSame(1, Pedido::query()->withoutGlobalScopes()->where('numero', 1039)->count());
        $this->assertSame('taller', $enTaller->fresh()->forma_entrega);
    }

    private function envioDeTransportista(string $clave): int
    {
        return Transportista::query()->where('clave', $clave)->value('id');
    }

    public function test_no_corre_en_produccion(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\RuntimeException::class);
        app(DemoEntregasSeeder::class)->run();
    }
}
