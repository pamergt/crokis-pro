<?php

namespace Tests\Feature\Sucursales;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\MedioDePago;
use App\Enums\TipoDeCobro;
use App\Livewire\Taller\Sucursales;
use App\Models\Catalogo\Tecnica;
use App\Models\Finanzas\Pago;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Permiso;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

use function Livewire\invade;

/**
 * Lo que comparten las pruebas de Sucursales: sucursales con su dueño, una
 * persona con membresía en varias, el reloj fijo en el viernes 4 de septiembre
 * de 2026 (12:00, hora de Guatemala) y atajos para armar pedidos entregados y
 * activos, cobros, insumos y horas de producción en cada una.
 *
 * Con esa fecha, «7 días» va del 29 de agosto al 4 de septiembre, «30 días» del
 * 6 de agosto al 4 de septiembre y «Este mes» del 1 al 4; la semana de producción
 * va del lunes 31 de agosto al domingo 6 de septiembre.
 */
abstract class PruebaDeSucursales extends TestCase
{
    private int $numero = 1001;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-04 12:00:00');
    }

    /**
     * Una sucursal activa con su dueño y un plan (por defecto, con reportes).
     *
     * @param  array<string, mixed>  $atributos
     */
    protected function sucursal(string $nombre, array $atributos = [], bool $conReportes = true): Taller
    {
        $plan = Plan::query()->firstOrCreate(
            ['clave' => $conReportes ? 'con-reportes' : 'sin-reportes'],
            ['nombre' => $conReportes ? 'Con reportes' : 'Sin reportes', 'precio_mensual_centavos' => $conReportes ? 34_900 : 0, 'precio_anual_centavos' => 0, 'incluye_reportes' => $conReportes],
        );

        return $this->crearTaller(['nombre' => $nombre, ...$atributos], $plan);
    }

    /**
     * Una persona con un rol en cada sucursal que se le pasa.
     *
     * @param  list<array{0: Taller, 1: ClaveRol}|array{0: Taller, 1: ClaveRol, 2: EstadoMembresia}>  $membresias
     */
    protected function persona(array $membresias): Usuario
    {
        $persona = Usuario::factory()->create()->refresh();

        foreach ($membresias as $membresia) {
            $this->crearMiembro($membresia[0], $membresia[1], $membresia[2] ?? EstadoMembresia::Activo, usuario: $persona);
        }

        return $persona;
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
     * El componente, visto por la persona trabajando en `$actual`, ya cargado (sin el skeleton).
     */
    protected function pantalla(Usuario $persona, Taller $actual, ?string $rango = null): Testable
    {
        $this->trabajarEn($actual, $persona);

        return Livewire::withoutLazyLoading()
            ->withQueryParams($rango === null ? [] : ['rango' => $rango])
            ->test(Sucursales::class);
    }

    /**
     * Llama una acción del componente por la petición de actualización de Livewire de verdad
     * (con sesión y middleware), que es lo que ve el navegador: `Livewire::test()` no
     * pasa por la sesión, y «Ver reportes» cambia de sucursal en ella.
     *
     * @param  list<string>  $parametros
     */
    protected function llamar(Usuario $persona, Taller $actual, string $accion, array $parametros): TestResponse
    {
        $snapshot = json_encode(invade($this->pantalla($persona, $actual))->lastState->getSnapshot());

        return $this->entrarComo($persona, $actual)->postJson(app('livewire')->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => $accion, 'params' => $parametros]]]],
        ], ['X-Livewire' => '1']);
    }

    protected function cliente(Taller $taller, string $nombre = 'Colegio Belén'): Cliente
    {
        return Cliente::query()->create(['taller_id' => $taller->id, 'nombre' => $nombre, 'telefono' => '5550 1001'])->refresh();
    }

    /**
     * Un pedido entregado en taller en ese instante (hora de Guatemala) por `$centavos`; se prometió el mismo día.
     */
    protected function venta(Taller $taller, string $entregadoEn, int $centavos, ?string $promesa = null): Pedido
    {
        $entregado = Carbon::parse($entregadoEn);

        return $this->pedido($taller, $promesa ?? $entregado->toDateString(), EstadoPedido::EntregadoEnTaller, $centavos, $entregado);
    }

    /**
     * Un pedido en curso (sin entregar) que se entrega ese día.
     */
    protected function activo(Taller $taller, string $entrega, EstadoPedido $estado = EstadoPedido::EnProduccion, int $centavos = 100_000): Pedido
    {
        return $this->pedido($taller, $entrega, $estado, $centavos);
    }

    private function pedido(Taller $taller, string $entrega, EstadoPedido $estado, int $centavos, ?Carbon $entregado = null): Pedido
    {
        $pedido = new Pedido([
            'taller_id' => $taller->id,
            'numero' => $this->numero++,
            'cliente_id' => $this->cliente($taller, 'Cliente '.$this->numero)->id,
            'fecha_entrega' => $entrega,
            'total_centavos' => $centavos,
        ]);
        $pedido->forceFill([
            'estado' => $estado,
            'entregado_at' => $entregado,
            'created_at' => ($entregado ?? now())->copy()->subDays(10),
        ])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->id,
            'pedido_id' => $pedido->id,
            'descripcion' => 'Trabajo suelto',
            'cantidad' => 1,
            'precio_unitario_centavos' => $centavos,
        ]);

        return $pedido->refresh();
    }

    protected function pago(Pedido $pedido, int $centavos): Pago
    {
        return Pago::query()->create([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->id,
            'tipo' => TipoDeCobro::Parcial,
            'monto_centavos' => $centavos,
            'fecha' => '2026-09-01',
            'forma' => MedioDePago::Efectivo,
            'concepto' => 'Abono parcial',
        ]);
    }

    protected function insumo(Taller $taller, string $nombre, float $existencia, float $reorden): Insumo
    {
        return Insumo::query()->create([
            'taller_id' => $taller->id,
            'nombre' => $nombre,
            'categoria' => 'tintas',
            'unidad' => 'galones',
            'existencia' => $existencia,
            'punto_reorden' => $reorden,
            'avisar_reorden' => true,
        ]);
    }

    /**
     * Horas de producción por día de lunes a viernes (para medir la capacidad de la semana).
     */
    protected function horario(Taller $taller, int $horasPorDia = 8): void
    {
        foreach (range(1, 5) as $dia) {
            TallerHorario::query()->create(['taller_id' => $taller->id, 'dia_semana' => $dia, 'abierto' => true, 'desde' => '08:00', 'hasta' => '17:00', 'horas_produccion' => $horasPorDia]);
        }
    }

    /**
     * Un trabajo programado en una máquina el día dado.
     */
    protected function programar(Pedido $pedido, string $fecha, int $horas): Programacion
    {
        $tecnica = Tecnica::query()->firstOrCreate(['clave' => 'serigrafia'], ['nombre' => 'Serigrafía', 'orden' => 1, 'activa' => true]);
        $maquina = Maquina::query()->firstOrCreate(
            ['taller_id' => $pedido->taller_id, 'nombre' => 'Pulpo automático'],
            ['tecnica_id' => $tecnica->id, 'tipo' => 'Pulpo automático', 'cantidad' => 1, 'horas_por_semana' => 40],
        );

        return Programacion::query()->create([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->id,
            'maquina_id' => $maquina->id,
            'fecha' => $fecha,
            'horas' => $horas,
        ]);
    }
}
