<?php

namespace Database\Seeders\VisonDigital;

use Illuminate\Support\Str;

/**
 * Decide qué pedidos tuvo cada sucursal en los últimos cuatro meses: cuántos,
 * de quién, de qué y en qué estado están hoy. Todo se calcula contra el día de
 * la siembra, así que la demostración nunca queda vieja.
 *
 * El volumen, la tendencia (cuánto se vendió en cada mes), los atrasos de hoy
 * y la forma de entrega salen de `Sucursal::$volumen`. Todavía no escribe nada
 * en la base: eso lo hace `Pedidos`.
 */
final class PlanDePedidos
{
    /**
     * Cómo nacen los pedidos en curso: [días desde que se creó (mín, máx), días hasta la entrega (mín, máx)].
     *
     * @var array<string, array{0: array{0: int, 1: int}, 1: array{0: int, 1: int}}>
     */
    private const EN_CURSO = [
        'recibido' => [[0, 2], [7, 16]],
        'aprobado' => [[1, 5], [3, 14]],
        'en_produccion' => [[3, 12], [0, 9]],
        'listo' => [[6, 14], [0, 4]],
        'listo_para_entregar' => [[8, 16], [0, 3]],
    ];

    /** A quién se le atrasa el pedido, en vueltas: unos en producción, otros ya listos o aprobados. */
    private const COLA_DE_ATRASOS = ['en_produccion', 'listo', 'en_produccion', 'aprobado', 'listo_para_entregar', 'en_produccion'];

    private const NOTAS = [
        'Entregar antes de las 10 de la mañana.',
        'El cliente pide factura a nombre de la empresa.',
        'Confirmar tallas por WhatsApp antes de cortar.',
        'Empacar por docena y rotular cada caja.',
        'Es para un evento: no se puede mover la fecha.',
        'Cliente nuevo: confirmar el arte final antes de producir.',
    ];

    /**
     * Qué productos pide cada tipo de cliente (1 = lo más típico). Una empresa pide de todo; un
     * colegio, uniformes y sudaderos; una persona, lo que se regala. Lo que no está en la lista casi no se pide.
     *
     * @var array<string, array<string, float>>
     */
    private const AFINIDAD = [
        'persona' => ['taza' => 1, 'playera' => 1, 'gorra' => 0.8, 'sudadero' => 0.5, 'polo' => 0.3],
        'colegio' => ['playera' => 1, 'sudadero' => 1, 'polo' => 0.8, 'bolsa_manta' => 0.6, 'gorra' => 0.5, 'taza' => 0.4],
        'evento' => ['playera' => 1, 'gorra' => 0.8, 'sudadero' => 0.5, 'bolsa_manta' => 0.5, 'taza' => 0.3],
        'institucion' => ['polo' => 1, 'playera' => 0.8, 'bolsa_manta' => 0.6, 'taza' => 0.6, 'gorra' => 0.5],
    ];

    /** Lo más que pide de una vez, por tipo de cliente: una persona o un negocio chico no encargan por mayor. */
    private const TOPE_DE_PIEZAS = ['persona' => 48, 'institucion' => 300];

    /** Tope de un negocio propio de la sucursal (no de una cadena). */
    private const TOPE_DE_NEGOCIO_CHICO = 150;

    private const UBICACIONES = ['Pecho completo', 'Pecho izquierdo', 'Espalda', 'Frente y espalda', 'Manga izquierda'];

    /** @var array<string, list<int>> tallas → reparto base */
    private array $pesosDeTallas = [];

    /**
     * @return list<PedidoPlaneado> en orden de creación, ya numerados
     */
    public function planear(Plaza $plaza): array
    {
        $v = $plaza->sucursal->volumen;
        $azar = $plaza->azar;
        $planeados = [
            ...$this->entregados($plaza),
            ...$this->enCurso($plaza),
            ...$this->descartados($plaza, 'borrador', (int) $v['borradores']),
            ...$this->descartados($plaza, 'rechazado', (int) $v['rechazados']),
        ];

        usort($planeados, static fn (PedidoPlaneado $a, PedidoPlaneado $b): int => $a->creado <=> $b->creado);

        $numero = (int) $plaza->taller->siguiente_numero_pedido;
        $sobrepagoPendiente = (bool) ($v['sobrepago'] ?? false);

        foreach ($planeados as $pedido) {
            $pedido->numero = $numero++;

            if ($sobrepagoPendiente && $pedido->estado === 'entregado_en_taller' && ! $pedido->conSaldoPendiente) {
                $pedido->sobrepago = true;
                $sobrepagoPendiente = false;
            }

            $pedido->conArte = $pedido->estaCobrable() && $azar->chance(0.06);
        }

        return $planeados;
    }

    /**
     * La mayoría: pedidos ya entregados, repartidos en cuatro tramos de un mes
     * según la tendencia de la sucursal (de más viejo a más nuevo).
     *
     * @return list<PedidoPlaneado>
     */
    private function entregados(Plaza $plaza): array
    {
        $v = $plaza->sucursal->volumen;
        $azar = $plaza->azar;
        $enCurso = array_sum($v['en_curso']) + count($v['listo_para_entregar']);
        $cantidad = (int) $v['pedidos'] - $enCurso - (int) $v['borradores'] - (int) $v['rechazados'];
        $pedidos = [];

        foreach ($this->tramos($v, $cantidad, $enCurso) as $tramo) {
            $plazo = $azar->entre($v['plazo'][0], $v['plazo'][1]);
            $creadoHace = $azar->entre((3 - $tramo) * 30 + 1, (3 - $tramo) * 30 + 30);
            $entregaHace = $creadoHace - $plazo;

            // Un pedido del último tramo no puede entregarse en el futuro.
            if ($entregaHace < 1) {
                $entregaHace = $azar->entre(1, 3);
                $creadoHace = $entregaHace + $plazo;
            }

            $tarde = ! $azar->chance((float) $v['puntualidad']);
            $retraso = $tarde ? $azar->entre(1, 5) : 0;
            $adelanto = ! $tarde && $azar->chance(0.4) ? $azar->entre(1, 2) : 0;
            $entregadoHace = max(1, $entregaHace - $retraso + $adelanto);

            $cliente = $this->cliente($plaza);
            $pedido = new PedidoPlaneado(
                uuid: (string) Str::uuid7(),
                estado: 'entregado_en_taller',
                cliente: $cliente,
                renglones: $this->renglones($plaza, $cliente),
                creado: $plaza->diaLaboral($creadoHace, $azar->entre(8, 17), $azar->entre(0, 59)),
                entrega: Calendario::habil($plaza->hoy()->subDays($entregaHace), -1),
                entregadoAt: $plaza->diaLaboral($entregadoHace, $azar->entre(9, 16), $azar->entre(0, 59)),
                formaDeEntrega: $azar->chance((float) $v['domicilio']) ? 'domicilio' : 'taller',
                creadoPorId: $this->quienLoCreo($plaza),
            );

            $pedido->conSaldoPendiente = $creadoHace > 28 && $azar->chance((float) $v['cobros_pendientes']);
            $pedido->hora = $azar->chance(0.2) ? $azar->uno(['09:00', '10:00', '14:00', '16:00']) : null;
            $pedido->notas = $azar->chance(0.08) ? $azar->uno(self::NOTAS) : null;
            $pedido->envio = $pedido->esADomicilio() ? $this->envio($plaza, null, 'entregado') : null;
            $pedidos[] = $pedido;
        }

        return $pedidos;
    }

    /**
     * En qué tramo de un mes (0 = el más viejo, 3 = el más nuevo) cae cada pedido entregado. Lo que
     * está en curso ya cuenta en el último tramo, así que ahí se entregó menos; la tendencia sale
     * de todos los pedidos registrados, no solo de los entregados.
     *
     * @param  array<string, mixed>  $v
     * @return list<int>
     */
    private function tramos(array $v, int $entregados, int $enCurso): array
    {
        $registrados = (int) $v['pedidos'] - (int) $v['borradores'] - (int) $v['rechazados'];
        $pesos = array_values($v['tendencia']);
        $ultimo = min($entregados, max((int) round($pesos[3] * $registrados * 0.4), (int) round($pesos[3] * $registrados) - $enCurso));
        $resto = $entregados - $ultimo;
        $anteriores = array_slice($pesos, 0, 3);
        $tramos = [];
        $asignados = 0;

        foreach ($anteriores as $tramo => $peso) {
            $cuantos = (int) floor($resto * $peso / array_sum($anteriores));
            $tramos = [...$tramos, ...array_fill(0, $cuantos, $tramo)];
            $asignados += $cuantos;
        }

        // Lo que sobra del redondeo va al tramo más nuevo de los anteriores.
        $tramos = [...$tramos, ...array_fill(0, $resto - $asignados, 2), ...array_fill(0, $ultimo, 3)];

        return $tramos;
    }

    /**
     * Lo que está en marcha hoy: recibidos, aprobados, en producción, listos y
     * listos para entregar. Algunos ya pasaron su fecha de entrega: son los atrasados.
     *
     * @return list<PedidoPlaneado>
     */
    private function enCurso(Plaza $plaza): array
    {
        $v = $plaza->sucursal->volumen;
        $azar = $plaza->azar;
        $huecos = [];

        foreach (self::EN_CURSO as $estado => [$creado, $entrega]) {
            $cuantos = $estado === 'listo_para_entregar' ? count($v['listo_para_entregar']) : (int) ($v['en_curso'][$estado] ?? 0);

            for ($i = 0; $i < $cuantos; $i++) {
                $huecos[] = [
                    'estado' => $estado,
                    'creadoHace' => $azar->entre($creado[0], $creado[1]),
                    'entregaHace' => -$azar->entre($entrega[0], $entrega[1]),
                    'envio' => $estado === 'listo_para_entregar' ? $v['listo_para_entregar'][$i] : null,
                ];
            }
        }

        // Los atrasados: la fecha de entrega ya pasó y el pedido sigue sin entregarse.
        $porAtrasar = (int) $v['atrasados'];
        $atrasados = [];

        for ($vuelta = 0; $vuelta < 20 && $porAtrasar > 0; $vuelta++) {
            foreach (self::COLA_DE_ATRASOS as $estado) {
                foreach ($huecos as $posicion => $hueco) {
                    if ($porAtrasar > 0 && $hueco['estado'] === $estado && ! isset($atrasados[$posicion])) {
                        $atraso = $azar->entre(1, (int) $v['maximo_atraso']);
                        $huecos[$posicion]['entregaHace'] = $atraso;
                        $huecos[$posicion]['creadoHace'] = max($hueco['creadoHace'], $atraso + $azar->entre(5, 9));
                        $atrasados[$posicion] = true;
                        $porAtrasar--;

                        break;
                    }
                }
            }
        }

        $pedidos = [];

        foreach ($huecos as $hueco) {
            $cliente = $this->cliente($plaza);
            $pedido = new PedidoPlaneado(
                uuid: (string) Str::uuid7(),
                estado: $hueco['estado'],
                cliente: $cliente,
                renglones: $this->renglones($plaza, $cliente),
                creado: $plaza->diaLaboral($hueco['creadoHace'], $azar->entre(8, 17), $azar->entre(0, 59)),
                entrega: Calendario::habil($plaza->hoy()->subDays($hueco['entregaHace']), $hueco['entregaHace'] > 0 ? -1 : 1),
                entregadoAt: null,
                formaDeEntrega: ($hueco['envio'][0] ?? ($azar->chance((float) $v['domicilio']) ? 'domicilio' : 'taller')),
                creadoPorId: $this->quienLoCreo($plaza),
            );

            $pedido->atrasado = $hueco['entregaHace'] > 0;
            $pedido->hora = $azar->chance(0.2) ? $azar->uno(['09:00', '10:00', '14:00', '16:00']) : null;
            $pedido->notas = $azar->chance(0.08) ? $azar->uno(self::NOTAS) : null;

            if ($hueco['envio'] !== null && $hueco['envio'][0] === 'domicilio') {
                $pedido->envio = [$hueco['envio'][2], $hueco['envio'][3], $hueco['envio'][1]];
            }

            $pedidos[] = $pedido;
        }

        return $pedidos;
    }

    /**
     * Borradores (se cotizó, el cliente no confirmó) y rechazados, de las últimas semanas.
     *
     * @return list<PedidoPlaneado>
     */
    private function descartados(Plaza $plaza, string $estado, int $cuantos): array
    {
        $azar = $plaza->azar;
        $pedidos = [];

        for ($i = 0; $i < $cuantos; $i++) {
            $cliente = $this->cliente($plaza);
            $creadoHace = $estado === 'borrador' ? $azar->entre(1, 9) : $azar->entre(5, 25);

            $pedidos[] = new PedidoPlaneado(
                uuid: (string) Str::uuid7(),
                estado: $estado,
                cliente: $cliente,
                renglones: $this->renglones($plaza, $cliente),
                creado: $plaza->diaLaboral($creadoHace, 11, $azar->entre(0, 59)),
                entrega: Calendario::habil($plaza->hoy()->subDays(-$azar->entre(10, 20)), 1),
                entregadoAt: null,
                formaDeEntrega: 'taller',
                creadoPorId: $this->quienLoCreo($plaza),
            );
        }

        return $pedidos;
    }

    /**
     * Cómo sale un envío: [modo, transportista, fase].
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function envio(Plaza $plaza, ?string $transportista, string $fase): array
    {
        $azar = $plaza->azar;
        $nacional = $azar->chance((float) $plaza->sucursal->volumen['nacional']);

        return $nacional
            ? ['nacional', $transportista ?? $azar->uno(['cargo', 'forza', 'guatex']), $fase]
            : ['mensajero', $transportista ?? $azar->uno(['propio', 'propio', 'moto']), $fase];
    }

    private function cliente(Plaza $plaza): ClienteSembrado
    {
        $pesos = [];

        foreach ($plaza->clientes as $posicion => $cliente) {
            $pesos[$posicion] = $cliente->peso;
        }

        return $plaza->clientes[$plaza->azar->ponderado($pesos)];
    }

    /** Casi siempre lo registra Ventas; a veces la gerencia y rara vez Dirección. */
    private function quienLoCreo(Plaza $plaza): int
    {
        $azar = $plaza->azar;
        $personal = $plaza->personal;

        return match (true) {
            $azar->chance(0.8) => $azar->uno($personal->ventas),
            $azar->chance(0.8) => $personal->gerente,
            default => $personal->direccion,
        };
    }

    /**
     * Uno, dos o tres renglones con servicios de la sucursal, cantidades
     * típicas, el precio de catálogo para esa cantidad y, a veces, uno especial.
     *
     * @return non-empty-list<RenglonPlaneado>
     */
    private function renglones(Plaza $plaza, ClienteSembrado $cliente): array
    {
        $v = $plaza->sucursal->volumen;
        $azar = $plaza->azar;
        $pesos = [];

        $afinidad = self::AFINIDAD[$cliente->tipo] ?? null;

        foreach ($plaza->servicios as $nombre => $servicio) {
            $pesos[$nombre] = $servicio->peso * ($v['pesos'][$servicio->tecnica] ?? 1)
                * ($afinidad === null ? 1 : ($afinidad[$servicio->tipo] ?? 0.1));
        }

        $renglones = [];

        for ($i = (int) $azar->ponderado([1 => 78, 2 => 17, 3 => 5]); $i > 0 && $pesos !== []; $i--) {
            $nombre = (string) $azar->ponderado($pesos);
            unset($pesos[$nombre]);
            $renglones[] = $this->renglon($plaza, $plaza->servicios[$nombre], $cliente);
        }

        return $renglones;
    }

    private function renglon(Plaza $plaza, ServicioDelCatalogo $servicio, ClienteSembrado $cliente): RenglonPlaneado
    {
        $azar = $plaza->azar;
        $escala = (float) $plaza->sucursal->volumen['escala_de_cantidades'];
        $cantidad = $azar->enDeclive($servicio->cantidades, 0.4);

        if ($escala !== 1.0) {
            $cantidad = max(6, (int) (round($cantidad * $escala / 6) * 6));
        }

        $tope = self::TOPE_DE_PIEZAS[$cliente->tipo] ?? ($cliente->tipo === 'empresa' && ! $cliente->esDeCadena ? self::TOPE_DE_NEGOCIO_CHICO : null);
        $cantidad = $tope === null ? $cantidad : max(6, min($cantidad, $tope));

        $catalogo = $servicio->precioPara($cantidad);
        $especial = $cliente->preciosEspeciales[$servicio->nombre] ?? null;

        // Un precio acordado solo se aplica si le conviene al cliente; fuera de eso, a veces se negocia uno puntual.
        if ($especial === null && $azar->chance(0.06)) {
            $especial = intdiv($catalogo * (100 - $azar->uno([5, 8, 10])), 50) * 50;
        }

        return new RenglonPlaneado(
            servicio: $servicio,
            descripcion: $azar->uno($servicio->descripciones),
            tecnicaDetalle: $this->tecnicaDetalle($servicio),
            cantidad: $cantidad,
            precioUnitarioCentavos: $catalogo,
            precioEspecialCentavos: $especial !== null && $especial < $catalogo ? $especial : null,
            especificacion: $this->especificacion($servicio, $azar),
            tallas: $this->tallas($servicio, $cantidad, $azar),
        );
    }

    private function tecnicaDetalle(ServicioDelCatalogo $servicio): string
    {
        return match ($servicio->tecnica) {
            'serigrafia' => 'Serigrafía · '.$servicio->valores['tintas'],
            'bordado' => 'Bordado · '.Str::lower(str_replace('Hasta ', '', $servicio->valores['hilos'])),
            'dtf' => 'Transfer DTF',
            'sublimacion' => 'Sublimación',
            default => 'Vinil de corte',
        };
    }

    /**
     * Lo del servicio, con la ubicación del arte variada de vez en cuando.
     *
     * @return array<string, string>
     */
    private function especificacion(ServicioDelCatalogo $servicio, Azar $azar): array
    {
        $valores = $servicio->valores;

        if (isset($valores['ubicacion']) && $azar->chance(0.4)) {
            $valores['ubicacion'] = $azar->uno(self::UBICACIONES);
        }

        return $valores;
    }

    /**
     * Reparte las piezas entre las tallas del servicio, con más en las del medio.
     *
     * @return array<string, int>
     */
    private function tallas(ServicioDelCatalogo $servicio, int $cantidad, Azar $azar): array
    {
        $tallas = $servicio->tallas;

        if ($tallas === []) {
            return [];
        }

        if (count($tallas) === 1) {
            return [$tallas[0] => $cantidad];
        }

        $centro = (count($tallas) - 1) / 2 + 0.3;
        $pesos = [];

        foreach ($tallas as $posicion => $talla) {
            $pesos[$talla] = exp(-(($posicion - $centro) ** 2) / 2.2) * (0.8 + $azar->decimal() * 0.4);
        }

        $total = array_sum($pesos);
        $reparto = [];
        $restante = $cantidad;
        $ultima = array_key_last($pesos);

        foreach ($pesos as $talla => $peso) {
            $piezas = $talla === $ultima ? $restante : min($restante, (int) round($cantidad * $peso / $total));
            $reparto[(string) $talla] = $piezas;
            $restante -= $piezas;
        }

        return array_filter($reparto, static fn (int $piezas): bool => $piezas > 0);
    }
}
