<?php

namespace Database\Seeders\VisonDigital;

use App\Enums\FaseDeEnvio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Los envíos de los pedidos a domicilio: los ya entregados (cerrados) y los
 * que van en alguna de las siete fases, con su historial de movimientos. Con
 * las mismas convenciones de Entregas: mensajero propio o moto en la ciudad,
 * transportista con guía para el interior, fases movidas a mano.
 */
final class Envios
{
    private const PREFIJOS_DE_GUIA = ['cargo' => 'CE-', 'forza' => 'FZ-', 'guatex' => 'GTX-'];

    /** @var array<string, int> clave del transportista → id */
    private array $transportistas;

    public function __construct()
    {
        $this->transportistas = DB::table('plataforma.transportistas')->pluck('id', 'clave')->all();
    }

    /**
     * La fila de `logistica.envios` y las de su historial (sin ids de pedido ni de envío).
     *
     * @return array{envio: array<string, mixed>, historial: list<array<string, mixed>>}|null
     */
    public function de(Plaza $plaza, PedidoPlaneado $pedido, Cronologia $cronologia): ?array
    {
        if ($pedido->envio === null || $cronologia->listoParaEntregar === null) {
            return null;
        }

        [$modo, $transportista, $claveDeFase] = $pedido->envio;
        $fase = FaseDeEnvio::from($claveDeFase);
        $azar = $plaza->azar;
        $nacional = $modo === 'nacional';
        $entregado = $fase === FaseDeEnvio::Entregado;

        $peso = round($pedido->totalDePiezas() * 0.22, 2);
        $inicio = $cronologia->listoParaEntregar;
        // (un envío en marcha termina a lo más ahora: ningún evento de su historial cae en el futuro)
        $fin = $entregado ? $pedido->entregadoAt : $plaza->ahora->subMinutes(30)->max($inicio->addMinute())->min($plaza->ahora);

        $envio = [
            'taller_id' => $plaza->taller->getKey(),
            'modo' => $modo,
            'transportista_id' => $this->transportistas[$transportista],
            'guia' => $nacional && $fase->orden() >= FaseDeEnvio::GuiaGenerada->orden()
                ? (self::PREFIJOS_DE_GUIA[$transportista] ?? '').$azar->entre(100_000, 999_999)
                : null,
            'mensajero_nombre' => $transportista === 'propio' ? $plaza->personal->nombres[$plaza->personal->operarios[0]] : null,
            'destino' => Str::limit($pedido->cliente->direccion.' · '.$pedido->cliente->contacto, 250, ''),
            'llegada_comprometida_el' => ($entregado ? $pedido->entrega : $pedido->entrega->addDay())->toDateString(),
            'bultos' => max(1, (int) ceil($peso / 20)),
            'peso_kg' => number_format($peso, 2, '.', ''),
            // Un envío nacional recién por empacar todavía no tiene cotizado el flete.
            'costo_centavos' => $nacional && $fase === FaseDeEnvio::PorEmpacar ? null : $this->costo($modo, $transportista, $azar),
            'paga' => $azar->chance(0.65) ? 'cliente' : 'taller',
            'fase' => $fase->value,
            'cliente_avisado_at' => $entregado ? $fin->subDay()->toIso8601String() : null,
            'entregado_at' => $entregado ? $fin->toIso8601String() : null,
            'cerrado_at' => $entregado ? $fin->toIso8601String() : null,
            'created_at' => $inicio->toIso8601String(),
            'updated_at' => $fin->toIso8601String(),
        ];

        return ['envio' => $envio, 'historial' => $this->historial($plaza, $fase, $inicio, $fin)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function historial(Plaza $plaza, FaseDeEnvio $fase, CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        $camino = array_slice(FaseDeEnvio::cases(), 0, $fase->orden() + 1);
        $pasos = count($camino);
        $anterior = null;
        $filas = [];

        foreach ($camino as $posicion => $paso) {
            $momento = $pasos === 1 ? $inicio : $inicio->addSeconds((int) round($inicio->diffInSeconds($fin, false) * $posicion / ($pasos - 1)));

            $filas[] = [
                'taller_id' => $plaza->taller->getKey(),
                'fase_anterior' => $anterior?->value,
                'fase_nueva' => $paso->value,
                'nota' => $anterior === null ? 'Envío registrado' : 'Movido a mano en el tablero',
                'usuario_id' => $plaza->personal->gerente,
                'ocurrido_at' => $momento->toIso8601String(),
            ];
            $anterior = $paso;
        }

        return $filas;
    }

    private function costo(string $modo, string $transportista, Azar $azar): int
    {
        return match (true) {
            $modo === 'nacional' => $azar->entre(230, 900) * 50,
            $transportista === 'moto' => $azar->entre(90, 240) * 50,
            default => $azar->entre(60, 190) * 50,
        };
    }
}
