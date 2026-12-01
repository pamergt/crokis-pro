<?php

namespace Database\Seeders;

use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Models\Ventas\PedidoItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * La agenda de Producción de «Mono Branding» con la forma del prototipo.
 * Completa las programaciones de esta semana que dejó DemoOperacionSeeder: les
 * suma trabajos en otros días (pedidos con más de un trabajo), deja trabajos
 * sin asignar en la bandeja (de pedidos nuevos y de uno que ya existía), un
 * pedido aprobado sin ninguna programación y pone a quien opera las máquinas
 * como responsable de lo que falta por hacer. Los atrasos ya vienen de
 * DemoOperacionSeeder: un trabajo cuya fecha pasó sin terminar y un pedido que
 * termina después de su entrega.
 *
 * Es idempotente: si el pedido de las playeras técnicas ya existe no hace nada.
 * Las fechas son relativas a esta semana. La consola corre con ámbito de
 * plataforma, por eso cada fila lleva su `taller_id`.
 */
class DemoProduccionSeeder extends Seeder
{
    private const TALLER = 'Mono Branding';

    /** Responsable de lo que falta por hacer en las máquinas de estos nombres cortos (el Operario). */
    private const MAQUINAS_DEL_OPERARIO = ['Pulpo 8', 'Pulpo 6', 'Plotter DTF', 'Prensa'];

    /**
     * Trabajos que se suman a pedidos que ya existen. Cliente | descripción
     * del pedido → [máquina, día de la semana (0 = lunes), horas].
     *
     * @var array<string, list<array{0: string, 1: int, 2: int}>>
     */
    private const TRABAJOS = [
        'Colegio Belén|Camisas serigrafía, 2 tintas' => [['Pulpo 8', 2, 7]],
        'Farmacia Galeno|Bolsas de manta' => [['Pulpo 6', 3, 6]],
        'Ruta Maya Café|Camisas full color' => [['Prensa', 4, 4]],
    ];

    /**
     * Trabajos sin máquina ni día de pedidos que ya existen: cliente | descripción → horas.
     *
     * @var array<string, int>
     */
    private const SIN_ASIGNAR = [
        'Ferretería El Roble|Camisas 1 tinta' => 3,
    ];

    /**
     * Pedidos aprobados que entran con su trabajo en la bandeja. Cada uno:
     * cliente, servicio, descripción, cantidad, precio unitario en centavos,
     * días hasta la entrega y horas.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: int}>
     */
    private const PEDIDOS_NUEVOS = [
        ['Xela Runners', 'Playera full color DTF', 'Playeras técnicas full color', 120, 7_000, 4, 5],
        ['Bar La Bodeguita', 'Gorra bordada', 'Gorras bordadas para la barra', 70, 5_800, 6, 4],
    ];

    private Taller $taller;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoProduccionSeeder no se ejecuta en producción.');
        }

        $taller = Taller::query()->where('nombre', self::TALLER)->first();

        if ($taller === null
            || ! Pedido::query()->where('taller_id', $taller->getKey())->exists()
            || PedidoItem::query()->where('taller_id', $taller->getKey())->where('descripcion', self::PEDIDOS_NUEVOS[0][2])->exists()) {
            return;
        }

        $this->taller = $taller;
        $ahora = CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'));
        $lunes = $ahora->startOfWeek(CarbonInterface::MONDAY);

        DB::transaction(function () use ($ahora, $lunes): void {
            $maquinas = Maquina::query()->where('taller_id', $this->taller->getKey())->pluck('id', 'nombre_corto');
            $luis = Usuario::query()->where('correo', 'luis@monobranding.gt')->value('id');
            $operario = Usuario::query()->where('correo', 'elder.ramirez@gmail.com')->value('id');

            $this->trabajosEnPedidosExistentes($maquinas->all(), $lunes, $luis);
            $this->sinAsignarEnPedidosExistentes($luis);
            $this->pedidosNuevos($ahora, $luis);
            $this->responsableDeLoQueFalta($maquinas->only(self::MAQUINAS_DEL_OPERARIO)->values()->all(), $lunes, $luis, $operario);
        });
    }

    /**
     * @param  array<string, int>  $maquinas  Nombre corto → id.
     */
    private function trabajosEnPedidosExistentes(array $maquinas, CarbonImmutable $lunes, ?int $responsable): void
    {
        foreach (self::TRABAJOS as $pedido => $trabajos) {
            $existente = $this->pedido($pedido);

            foreach ($trabajos as [$maquina, $dia, $horas]) {
                $this->trabajo($existente, $horas, $maquinas[$maquina], $lunes->addDays($dia), $responsable);
            }
        }
    }

    private function sinAsignarEnPedidosExistentes(?int $responsable): void
    {
        foreach (self::SIN_ASIGNAR as $pedido => $horas) {
            $this->trabajo($this->pedido($pedido), $horas, null, null, $responsable);
        }
    }

    private function pedidosNuevos(CarbonImmutable $ahora, ?int $responsable): void
    {
        $autor = Usuario::query()->where('correo', 'marta@monobranding.gt')->value('id');
        $numero = $this->taller->siguiente_numero_pedido;

        foreach (self::PEDIDOS_NUEVOS as [$cliente, $servicio, $descripcion, $cantidad, $precio, $dias, $horas]) {
            $creado = $ahora->subDay()->setTime(10, 15);

            $pedido = new Pedido([
                'taller_id' => $this->taller->getKey(),
                'numero' => $numero++,
                'cliente_id' => Cliente::query()->where('taller_id', $this->taller->getKey())->where('nombre', $cliente)->value('id'),
                'forma_entrega' => 'taller',
                'fecha_entrega' => $ahora->addDays($dias)->toDateString(),
                'forma_pago' => 'anticipo_50',
                'total_centavos' => $cantidad * $precio,
                'creado_por_id' => $autor,
            ]);
            $pedido->forceFill(['estado' => EstadoPedido::Aprobado, 'created_at' => $creado])->save();

            PedidoItem::query()->create([
                'taller_id' => $this->taller->getKey(),
                'pedido_id' => $pedido->getKey(),
                'servicio_id' => Servicio::query()->where('taller_id', $this->taller->getKey())->where('nombre', $servicio)->value('id'),
                'descripcion' => $descripcion,
                'cantidad' => $cantidad,
                'precio_unitario_centavos' => $precio,
            ]);

            $mockup = new Mockup(['taller_id' => $this->taller->getKey(), 'pedido_id' => $pedido->getKey(), 'enviado_at' => $creado->addHour()]);
            $mockup->forceFill(['estado' => EstadoMockup::Aprobado, 'aprobado_at' => $creado->addHours(5)])->save();

            foreach ([
                ['pedido.recibido', 'Pedido recibido', null, EstadoPedido::Recibido, $creado],
                ['pedido.aprobado', 'Cotizado y aprobado', EstadoPedido::Recibido, EstadoPedido::Aprobado, $creado->addHours(5)],
            ] as [$evento, $etiqueta, $de, $a, $cuando]) {
                PedidoHistorial::query()->create([
                    'taller_id' => $this->taller->getKey(),
                    'pedido_id' => $pedido->getKey(),
                    'evento' => $evento,
                    'etiqueta' => $etiqueta,
                    'estado_anterior' => $de?->value,
                    'estado_nuevo' => $a->value,
                    'usuario_id' => $autor,
                    'ocurrido_at' => $cuando,
                ]);
            }

            $this->trabajo($pedido, $horas, null, null, $responsable);
        }

        $this->taller->forceFill(['siguiente_numero_pedido' => $numero])->save();
    }

    /**
     * Lo que falta por hacer en las máquinas del Operario pasa a ser suyo; lo ya terminado queda como estaba.
     *
     * @param  list<int>  $maquinas
     */
    private function responsableDeLoQueFalta(array $maquinas, CarbonImmutable $lunes, ?int $anterior, ?int $operario): void
    {
        if ($operario === null) {
            return;
        }

        Programacion::query()
            ->where('taller_id', $this->taller->getKey())
            ->where('responsable_id', $anterior)
            ->where('estado', '!=', 'terminada')
            ->whereIn('maquina_id', $maquinas)
            ->whereBetween('fecha', [$lunes->toDateString(), $lunes->addDays(6)->toDateString()])
            ->update(['responsable_id' => $operario]);
    }

    /**
     * El pedido de ejemplo (aprobado o en producción) de un cliente, por su descripción.
     */
    private function pedido(string $cliente): Pedido
    {
        [$nombre, $descripcion] = explode('|', $cliente);

        return Pedido::query()
            ->where('taller_id', $this->taller->getKey())
            ->whereIn('estado', Programacion::PEDIDOS_PROGRAMABLES)
            ->whereHas('cliente', static fn ($consulta) => $consulta->where('nombre', $nombre))
            ->whereHas('items', static fn ($consulta) => $consulta->where('descripcion', $descripcion))
            ->firstOrFail();
    }

    private function trabajo(Pedido $pedido, int $horas, ?int $maquina, ?CarbonImmutable $fecha, ?int $responsable): void
    {
        $trabajo = new Programacion([
            'taller_id' => $this->taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'maquina_id' => $maquina,
            'responsable_id' => $responsable,
            'fecha' => $fecha?->toDateString(),
            'horas' => $horas,
        ]);
        $trabajo->forceFill(['estado' => 'pendiente'])->save();
    }
}
