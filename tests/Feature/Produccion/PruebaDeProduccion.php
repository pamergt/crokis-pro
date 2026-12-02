<?php

namespace Tests\Feature\Produccion;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Catalogo\Tecnica;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Produccion\CapacidadTecnica;
use App\Models\Produccion\Maquina;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoItem;
use Carbon\CarbonImmutable;

/**
 * Base de las pruebas de Producción: un taller con horario (lunes a viernes
 * 22 h, sábado 12 h, domingo cerrado = 122 h por semana), una persona de cada
 * rol, máquinas por técnica y una forma corta de crear pedidos y trabajos.
 *
 * La fecha de las pruebas es el miércoles 2 de diciembre de 2026: la semana
 * va del lunes 30 de noviembre al domingo 6 de diciembre. Todo se crea con
 * ámbito de plataforma; cada prueba fija después el taller con `trabajarEn()`.
 */
trait PruebaDeProduccion
{
    protected Taller $taller;

    protected Usuario $dueno;

    protected Usuario $gerente;

    protected Usuario $ventas;

    protected Usuario $operario;

    protected CarbonImmutable $lunes;

    private int $numeroDePedido = 2000;

    protected function prepararProduccion(): void
    {
        $this->travelTo('2026-12-02 10:00:00');

        $this->taller = $this->crearTaller()->refresh();
        $this->dueno = $this->duenoDe($this->taller);
        $this->gerente = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        $this->ventas = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $this->operario = $this->crearMiembro($this->taller, ClaveRol::Operario);

        $this->lunes = CarbonImmutable::parse('2026-11-30', $this->taller->zona_horaria ?? config('app.timezone'));
        $this->horario($this->taller);
    }

    /**
     * Las horas de producción de cada día, de lunes a domingo.
     *
     * @param  list<int>  $horas
     */
    protected function horario(Taller $taller, array $horas = [22, 22, 22, 22, 22, 12, 0]): void
    {
        foreach ($horas as $indice => $horasDelDia) {
            TallerHorario::query()->updateOrCreate(
                ['taller_id' => $taller->getKey(), 'dia_semana' => $indice + 1],
                [
                    'abierto' => $horasDelDia > 0,
                    'desde' => $horasDelDia > 0 ? '08:00' : null,
                    'hasta' => $horasDelDia > 0 ? '17:30' : null,
                    'horas_produccion' => $horasDelDia,
                ],
            );
        }
    }

    protected function tecnica(string $clave): Tecnica
    {
        $nombres = ['serigrafia' => 'Serigrafía', 'bordado' => 'Bordado', 'dtf' => 'Transfer DTF', 'vinil' => 'Vinil textil'];

        return Tecnica::query()->firstOrCreate(
            ['clave' => $clave],
            ['nombre' => $nombres[$clave] ?? ucfirst($clave), 'orden' => array_search($clave, array_keys($nombres), true) ?: 0, 'activa' => true],
        );
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function maquina(string $tecnica, string $corto, array $atributos = [], ?Taller $taller = null): Maquina
    {
        $taller ??= $this->taller;

        return Maquina::query()->create([
            'taller_id' => $taller->getKey(),
            'tecnica_id' => $this->tecnica($tecnica)->getKey(),
            'nombre' => $corto.' (nombre largo)',
            'nombre_corto' => $corto,
            'tipo' => 'Equipo',
            'cantidad' => 1,
            'piezas_por_hora' => 100,
            'horas_por_semana' => 40,
            ...$atributos,
        ])->refresh();
    }

    protected function capacidadDeTecnica(string $tecnica, int $declarada, ?int $real = null, ?Taller $taller = null): void
    {
        CapacidadTecnica::query()->create([
            'taller_id' => ($taller ?? $this->taller)->getKey(),
            'tecnica_id' => $this->tecnica($tecnica)->getKey(),
            'declarada_piezas_semana' => $declarada,
            'real_piezas_semana' => $real,
        ]);
    }

    /**
     * Un servicio de una categoría con la técnica dada.
     */
    protected function servicio(string $tecnica, int $dias = 3, ?Taller $taller = null): Servicio
    {
        $taller ??= $this->taller;
        $categoria = Categoria::query()->firstOrCreate(
            ['taller_id' => $taller->getKey(), 'nombre' => 'Categoría '.$tecnica],
            ['tecnica_id' => $this->tecnica($tecnica)->getKey()],
        );

        return Servicio::query()->firstOrCreate(
            ['taller_id' => $taller->getKey(), 'nombre' => 'Servicio '.$tecnica],
            ['categoria_id' => $categoria->getKey(), 'tipo_producto' => 'playera', 'dias_produccion' => $dias, 'requiere_mockup' => false],
        )->refresh();
    }

    /**
     * Un pedido con un renglón de la técnica dada. Por defecto, en producción y para entregar en una semana.
     *
     * @param  array{taller?: Taller, cliente?: string, producto?: string, cantidad?: int, entrega?: string, tecnica?: string|null}  $atributos
     */
    protected function pedido(EstadoPedido $estado = EstadoPedido::EnProduccion, array $atributos = []): Pedido
    {
        $taller = $atributos['taller'] ?? $this->taller;
        $tecnica = array_key_exists('tecnica', $atributos) ? $atributos['tecnica'] : 'serigrafia';

        $pedido = new Pedido([
            'taller_id' => $taller->getKey(),
            'numero' => ++$this->numeroDePedido,
            'cliente_id' => Cliente::query()->create(['taller_id' => $taller->getKey(), 'nombre' => $atributos['cliente'] ?? 'Colegio Belén', 'telefono' => '5548 2210'])->getKey(),
            'forma_entrega' => 'taller',
            'fecha_entrega' => $atributos['entrega'] ?? '2026-12-09',
            'total_centavos' => 100_000,
        ]);
        $pedido->forceFill(['estado' => $estado])->save();

        PedidoItem::query()->create([
            'taller_id' => $taller->getKey(),
            'pedido_id' => $pedido->getKey(),
            'servicio_id' => $tecnica !== null ? $this->servicio($tecnica, 3, $taller)->getKey() : null,
            'descripcion' => $atributos['producto'] ?? 'Camisas cuello redondo',
            'cantidad' => $atributos['cantidad'] ?? 120,
            'precio_unitario_centavos' => 4_500,
        ]);

        return $pedido->refresh();
    }

    /**
     * Un trabajo del pedido. Sin máquina o sin fecha está en la bandeja.
     */
    protected function trabajo(Pedido $pedido, ?Maquina $maquina = null, ?string $fecha = null, int $horas = 4, EstadoDeProgramacion $estado = EstadoDeProgramacion::Pendiente, ?Usuario $responsable = null): Programacion
    {
        $trabajo = new Programacion([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->getKey(),
            'maquina_id' => $maquina?->getKey(),
            'responsable_id' => $responsable?->getKey(),
            'fecha' => $fecha,
            'horas' => $horas,
        ]);
        $trabajo->forceFill(['estado' => $estado])->save();

        return $trabajo->refresh();
    }

    /**
     * Fija el ámbito como la persona de este taller (o de otro).
     */
    protected function como(Usuario $usuario, ?Taller $taller = null): static
    {
        return $this->trabajarEn($taller ?? $this->taller, $usuario);
    }
}
