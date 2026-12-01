<?php

namespace App\Services\Logistica;

use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Models\Logistica\Envio;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\Transportista;
use App\Models\Ventas\Pedido;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Arma el tablero de Entregas del taller actual.
 *
 * Aparece un pedido a domicilio cuando llega a «Listo para entregar»; el que
 * ya tiene envío sigue visible aunque su estado cambie. Los envíos cerrados
 * (entregados o devueltos) se ven hasta que termina la semana.
 */
final class TableroDeEntregas
{
    public function __construct(private readonly FechasDeEnvio $fechas) {}

    public function para(Taller $taller): Tablero
    {
        $ahora = CarbonImmutable::now($taller->zona_horaria ?? config('app.timezone'));

        $filas = [...$this->registrados($ahora), ...$this->porRegistrar($ahora)];

        $columnas = [];

        foreach (FaseDeEnvio::cases() as $fase) {
            $deLaFase = array_filter($filas, static fn (array $fila): bool => $fila['tarjeta']->fase === $fase);
            usort($deLaFase, $this->orden($fase));

            $columnas[$fase->value] = array_map(static fn (array $fila): TarjetaDeEntrega => $fila['tarjeta'], $deLaFase);
        }

        $cuenta = static fn (array $fases): int => array_sum(array_map(
            static fn (FaseDeEnvio $fase): int => count($columnas[$fase->value]),
            $fases,
        ));

        return new Tablero(
            columnas: $columnas,
            porSalir: $cuenta(FaseDeEnvio::porSalir()),
            enCamino: $cuenta(FaseDeEnvio::enCamino()),
            nacionalesSinGuia: count(array_filter($filas, static fn (array $fila): bool => $fila['tarjeta']->sinGuia())),
            cerradosEstaSemana: $cuenta(FaseDeEnvio::cerradas()),
        );
    }

    /**
     * Pedidos que ya tienen envío.
     *
     * @return list<array{tarjeta: TarjetaDeEntrega, llega: string, cerrado: int, numero: int}>
     */
    private function registrados(CarbonImmutable $ahora): array
    {
        $inicioDeSemana = $ahora->startOfWeek(CarbonInterface::MONDAY);

        $envios = Envio::query()
            ->with(['pedido.cliente', 'transportista'])
            // Un pedido eliminado ya no aparece (la relación respeta el borrado lógico).
            ->whereHas('pedido')
            ->where(static fn (Builder $consulta) => $consulta
                ->whereNotIn('fase', FaseDeEnvio::valoresCerrados())
                ->orWhere('cerrado_at', '>=', $inicioDeSemana))
            ->get();

        return $envios->map(function (Envio $envio) use ($ahora): array {
            $pedido = $envio->pedido;
            $llega = $envio->llegada_comprometida_el ?? $pedido->fecha_entrega;

            return [
                'tarjeta' => new TarjetaDeEntrega(
                    pedido: $pedido->uuid,
                    numero: 'PD-'.$pedido->numero,
                    cliente: $pedido->cliente->nombre,
                    destino: $envio->destino ?? $pedido->cliente->direccion,
                    transportista: $envio->transportista->nombre,
                    modo: $envio->modo,
                    guia: $envio->guia,
                    llega: $this->fechas->corta($llega),
                    fase: $envio->fase,
                    atrasada: ! $envio->fase->estaCerrada() && $this->estaVencido($pedido, $ahora),
                    registrado: true,
                ),
                'llega' => $llega->toDateString(),
                'cerrado' => $envio->cerrado_at?->getTimestamp() ?? 0,
                'numero' => $pedido->numero,
            ];
        })->all();
    }

    /**
     * Pedidos a domicilio listos para entregar a los que todavía nadie les
     * abrió el envío: esperan en «Por empacar» con la entrega local.
     *
     * @return list<array{tarjeta: TarjetaDeEntrega, llega: string, cerrado: int, numero: int}>
     */
    private function porRegistrar(CarbonImmutable $ahora): array
    {
        // El nombre con el que sale un envío recién abierto: el transportista de siempre del mensajero.
        $propio = Transportista::query()->activos()->where('clave', ModoDeEnvio::Mensajero->claveDeTransportistaPorDefecto())->value('nombre')
            ?? ModoDeEnvio::Mensajero->etiquetaCorta();

        $pedidos = Pedido::query()
            ->with('cliente')
            ->where('forma_entrega', 'domicilio')
            ->where('estado', EstadoPedido::ListoParaEntregar)
            ->whereNotIn('id', Envio::query()->select('pedido_id'))
            ->get();

        return $pedidos->map(fn (Pedido $pedido): array => [
            'tarjeta' => new TarjetaDeEntrega(
                pedido: $pedido->uuid,
                numero: 'PD-'.$pedido->numero,
                cliente: $pedido->cliente->nombre,
                destino: $pedido->cliente->direccion,
                transportista: $propio,
                modo: ModoDeEnvio::Mensajero,
                guia: null,
                llega: $this->fechas->corta($pedido->fecha_entrega),
                fase: FaseDeEnvio::PorEmpacar,
                atrasada: $this->estaVencido($pedido, $ahora),
                registrado: false,
            ),
            'llega' => $pedido->fecha_entrega->toDateString(),
            'cerrado' => 0,
            'numero' => $pedido->numero,
        ])->all();
    }

    /**
     * La fecha de entrega del pedido ya pasó, según el calendario del taller.
     */
    private function estaVencido(Pedido $pedido, CarbonImmutable $ahora): bool
    {
        return $pedido->fecha_entrega->toDateString() < $ahora->toDateString();
    }

    /**
     * Abiertos: por fecha de llegada y número. Cerrados: los más recientes primero.
     *
     * @return callable(array<string, mixed>, array<string, mixed>): int
     */
    private function orden(FaseDeEnvio $fase): callable
    {
        return static fn (array $a, array $b): int => $fase->estaCerrada()
            ? $b['cerrado'] <=> $a['cerrado']
            : [$a['llega'], $a['numero']] <=> [$b['llega'], $b['numero']];
    }
}
