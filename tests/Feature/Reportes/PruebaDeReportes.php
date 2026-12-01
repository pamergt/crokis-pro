<?php

namespace Tests\Feature\Reportes;

use App\Enums\ClaveRol;
use App\Enums\EstadoPedido;
use App\Enums\RangoDeReporte;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use App\Services\Reportes\Reporte;
use App\Services\Reportes\ReporteDelTaller;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Lo que comparten las pruebas de Reportes: un taller con su dueño, el reloj
 * fijo en el viernes 4 de septiembre de 2026 (12:00, hora de Guatemala) y
 * atajos para armar clientes, servicios, pedidos entregados y horas de máquina.
 *
 * Con esa fecha, «7 días» va del 29 de agosto al 4 de septiembre, «30 días»
 * del 6 de agosto al 4 de septiembre, «Este mes» del 1 al 4 y «Trimestre»
 * del 1 de julio al 4 de septiembre.
 */
abstract class PruebaDeReportes extends TestCase
{
    protected Taller $taller;

    private int $numero = 1001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-04 12:00:00');
        $this->taller = $this->crearTaller();
    }

    protected function miembro(ClaveRol $rol, ?Taller $taller = null): Usuario
    {
        $taller ??= $this->taller;

        return $rol === ClaveRol::Dueno ? $this->duenoDe($taller) : $this->crearMiembro($taller, $rol);
    }

    /**
     * Deja al rol con solo esos permisos (el rol es global: la prueba lo restaura al terminar su transacción).
     *
     * @param  list<string>  $claves
     */
    protected function limitarRol(ClaveRol $rol, array $claves): void
    {
        Rol::porClave($rol)->sincronizarPermisos(Permiso::query()->whereIn('clave', $claves)->pluck('id')->all());
    }

    /**
     * Un taller con un plan que incluye (o no) reportes.
     *
     * @param  array<string, mixed>  $atributos
     */
    protected function tallerConPlan(bool $incluyeReportes, array $atributos = []): Taller
    {
        $plan = Plan::query()->firstOrCreate(
            ['clave' => $incluyeReportes ? 'con-reportes' : 'sin-reportes'],
            ['nombre' => $incluyeReportes ? 'Con reportes' : 'Sin reportes', 'precio_mensual_centavos' => $incluyeReportes ? 34_900 : 0, 'precio_anual_centavos' => 0, 'incluye_reportes' => $incluyeReportes],
        );

        return $this->crearTaller($atributos, $plan);
    }

    protected function cliente(string $nombre, ?Taller $taller = null): Cliente
    {
        return Cliente::query()->create([
            'taller_id' => ($taller ?? $this->taller)->id,
            'nombre' => $nombre,
            'telefono' => '5550 1001',
        ])->refresh();
    }

    protected function tecnica(string $clave): Tecnica
    {
        $nombres = ['serigrafia' => 'Serigrafía', 'bordado' => 'Bordado', 'dtf' => 'Transfer DTF', 'sublimacion' => 'Sublimación'];

        return Tecnica::query()->firstOrCreate(
            ['clave' => $clave],
            ['nombre' => $nombres[$clave] ?? ucfirst($clave), 'orden' => array_search($clave, array_keys($nombres), true) ?: 0, 'activa' => true],
        );
    }

    /**
     * Un servicio del catálogo con una categoría de esa técnica (una por taller y técnica).
     */
    protected function servicio(string $nombre, string $tecnica = 'serigrafia', ?Taller $taller = null): Servicio
    {
        $taller ??= $this->taller;
        $tecnica = $this->tecnica($tecnica);
        $categoria = Categoria::query()->firstOrCreate(['taller_id' => $taller->id, 'tecnica_id' => $tecnica->id], ['nombre' => $tecnica->nombre]);

        return Servicio::query()->create([
            'taller_id' => $taller->id,
            'categoria_id' => $categoria->id,
            'nombre' => $nombre,
        ])->refresh();
    }

    /**
     * Un pedido entregado en taller en ese instante (hora de Guatemala), con
     * los renglones [servicio|null, piezas, precio por pieza en centavos]; el total es su suma.
     * Sin fecha prometida, se prometió para el día de la entrega.
     *
     * @param  list<array{Servicio|null, int, int}>  $renglones
     */
    protected function entregado(Cliente $cliente, string $entregadoEn, array $renglones, ?string $promesa = null, EstadoPedido $estado = EstadoPedido::EntregadoEnTaller): Pedido
    {
        $entregado = Carbon::parse($entregadoEn);
        $total = array_sum(array_map(static fn (array $renglon): int => $renglon[1] * $renglon[2], $renglones));

        $pedido = new Pedido([
            'taller_id' => $cliente->taller_id,
            'numero' => $this->numero++,
            'cliente_id' => $cliente->id,
            'fecha_entrega' => $promesa ?? $entregado->toDateString(),
            'total_centavos' => $total,
        ]);
        $pedido->forceFill([
            'estado' => $estado,
            'entregado_at' => $estado === EstadoPedido::EntregadoEnTaller ? $entregado : null,
            'created_at' => $entregado->copy()->subDays(10),
        ])->save();

        foreach ($renglones as [$servicio, $piezas, $precio]) {
            PedidoItem::query()->create([
                'taller_id' => $cliente->taller_id,
                'pedido_id' => $pedido->id,
                'servicio_id' => $servicio?->id,
                'descripcion' => $servicio?->nombre ?? 'Trabajo suelto',
                'cantidad' => $piezas,
                'precio_unitario_centavos' => $precio,
            ]);
        }

        return $pedido->refresh();
    }

    /**
     * Un pedido entregado de un solo renglón por `$totalCentavos`.
     */
    protected function venta(Cliente $cliente, string $entregadoEn, int $totalCentavos, ?string $promesa = null, ?Servicio $servicio = null): Pedido
    {
        return $this->entregado($cliente, $entregadoEn, [[$servicio, 1, $totalCentavos]], $promesa);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function maquina(string $nombre, int $horasPorSemana = 40, array $atributos = [], string $tecnica = 'serigrafia', ?Taller $taller = null): Maquina
    {
        return Maquina::query()->create([
            'taller_id' => ($taller ?? $this->taller)->id,
            'tecnica_id' => $this->tecnica($tecnica)->id,
            'nombre' => $nombre,
            'tipo' => $nombre,
            'cantidad' => 1,
            'horas_por_semana' => $horasPorSemana,
            ...$atributos,
        ])->refresh();
    }

    protected function trabajo(Pedido $pedido, Maquina $maquina, string $fecha, int $horas, string $estado = 'terminada'): Programacion
    {
        $trabajo = new Programacion([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->id,
            'maquina_id' => $maquina->id,
            'fecha' => $fecha,
            'horas' => $horas,
        ]);
        $trabajo->forceFill(['estado' => $estado])->save();

        return $trabajo;
    }

    /**
     * El reporte del taller para un rango, visto por una persona de ese taller.
     */
    protected function reporte(RangoDeReporte $rango, bool $conMontos = true, ?Taller $taller = null): Reporte
    {
        $taller ??= $this->taller;
        $this->trabajarEn($taller, $this->duenoDe($taller));

        return app(ReporteDelTaller::class)->generar($taller, $rango, $conMontos);
    }
}
