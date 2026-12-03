<?php

namespace Database\Seeders\VisionDigital;

use Illuminate\Support\Str;

/**
 * Decide qué pedidos tuvo cada sucursal en los últimos cuatro meses: cuántos,
 * de quién, de qué y en qué estado están hoy. Todo se calcula contra el día de
 * la siembra, así que la demostración nunca queda vieja.
 *
 * El volumen (cuántos pedidos se entregaron en cada mes), los atrasos de hoy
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
        'Confirmar el arte final por correo antes de imprimir.',
        'Sacar una prueba de color antes de tirar todo el pedido.',
        'Empacar en cajas de 500 y rotular cada una.',
        'Es para un evento: no se puede mover la fecha.',
        'Cliente nuevo: confirmar el arte final antes de producir.',
    ];

    /**
     * Qué servicios pide cada tipo de cliente (1 = lo más típico). Una empresa pide de todo; un
     * colegio, fotocopias, tarjetas y material para sus actividades; una persona, lo que usa o regala.
     * Lo que no está en la lista casi no se pide.
     *
     * @var array<string, array<string, float>>
     */
    private const AFINIDAD = [
        'persona' => [
            'Currículums' => 1, 'Fotocopias' => 1, 'Papel fotográfico' => 1, 'Photobooks' => 0.9, 'Encuadernado y anillado' => 0.8,
            'Stickers cuadrados y redondos' => 0.7, 'Laminados' => 0.7, 'Tarjetas de presentación' => 0.6, 'Tarjetas PVC' => 0.3, 'Afiches' => 0.3,
        ],
        'colegio' => [
            'Fotocopias' => 1, 'Bifoliares' => 0.8, 'Volantes' => 0.8, 'Encuadernado y anillado' => 0.7, 'Tarjetas PVC' => 0.7, 'Trifoliares' => 0.6,
            'Afiches' => 0.6, 'Entradas' => 0.6, 'Laminados' => 0.6, 'Agendas' => 0.5, 'Block de notas' => 0.5, 'Calendarios de pared' => 0.4, 'Photobooks' => 0.4,
            'Volantes en offset' => 0.4, 'Bifoliares en offset' => 0.3,
        ],
        'evento' => [
            'Entradas' => 1, 'Afiches' => 1, 'Volantes' => 1, 'Lonas publicitarias' => 0.8, 'Stickers cuadrados y redondos' => 0.6, 'Tarjetas PVC' => 0.6,
            'Afiches en offset' => 0.5, 'Volantes en offset' => 0.5, 'Impresión UV en material rígido' => 0.3, 'Photobooks' => 0.3,
        ],
        'institucion' => [
            'Trifoliares' => 1, 'Bifoliares' => 0.8, 'Hojas membretadas' => 0.8, 'Calendarios de pared' => 0.8, 'Volantes' => 0.7, 'Block de notas' => 0.7,
            'Afiches' => 0.6, 'Agendas' => 0.6, 'Tarjetas de presentación' => 0.6, 'Trifoliares en offset' => 0.5, 'Lonas publicitarias' => 0.4,
        ],
    ];

    /** Qué parte de la cantidad habitual pide, por tipo de cliente: una persona o un negocio chico no encargan por mayor. */
    private const FACTOR_DE_CANTIDAD = ['persona' => 0.3, 'institucion' => 0.8];

    /** Lo mismo para un negocio propio de la sucursal (no de una cadena). */
    private const FACTOR_DE_NEGOCIO_CHICO = 0.5;

    /** La compra mínima de la sucursal: ningún pedido baja de Q 50. */
    private const COMPRA_MINIMA_CENTAVOS = 5_000;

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
     * La mayoría: pedidos ya entregados, los de cada uno de los últimos cuatro meses
     * (`entregados`, de más viejo a más nuevo, con los tramos de 30 días de los reportes).
     *
     * @return list<PedidoPlaneado>
     */
    private function entregados(Plaza $plaza): array
    {
        $v = $plaza->sucursal->volumen;
        $azar = $plaza->azar;
        $pedidos = [];

        foreach ($this->tramos($v['entregados']) as $tramo) {
            // El tramo es la ventana en la que se entregó (la misma de los reportes: 30 días y los 30 anteriores);
            // el pedido se hizo el plazo de producción antes.
            $plazo = $azar->entre($v['plazo'][0], $v['plazo'][1]);
            $entregaHace = $azar->entre((3 - $tramo) * 30 + 1, (3 - $tramo) * 30 + 30);
            $creadoHace = $entregaHace + $plazo;

            $tarde = ! $azar->chance((float) $v['puntualidad']);
            $retraso = $tarde ? $azar->entre(1, 5) : 0;
            $adelanto = ! $tarde && $azar->chance(0.4) ? $azar->entre(1, 2) : 0;
            $entregadoHace = max(1, $entregaHace - $retraso + $adelanto);

            $cliente = $this->cliente($plaza);
            $renglones = $this->renglones($plaza, $cliente);
            $creado = $plaza->momentoLaboral($creadoHace, $azar);
            $entregado = $plaza->momentoLaboral($entregadoHace, $azar, 9, 17);

            // Un adelanto en un plazo corto deja la entrega el mismo día en que se hizo el pedido, y a veces antes de
            // la hora: nunca se entrega antes de crearse, así que el pedido se hizo el día hábil anterior a las 10:00.
            if ($entregado <= $creado) {
                $creado = $entregado->subDay()->setTime(10, 0);
                $creado = $creado->dayOfWeekIso === 7 ? $creado->subDay() : $creado;
            }

            $pedido = new PedidoPlaneado(
                uuid: (string) Str::uuid7(),
                estado: 'entregado_en_taller',
                cliente: $cliente,
                renglones: $renglones,
                creado: $creado,
                entrega: Calendario::habil($plaza->hoy()->subDays($entregaHace), -1),
                entregadoAt: $entregado,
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
     * En qué tramo de un mes (0 = el más viejo, 3 = el más nuevo) cae cada pedido entregado. Es la
     * forma de las entregas mes a mes: lo que muestran los reportes («completados» y «ventas» comparan
     * los últimos 30 días contra los 30 anteriores).
     *
     * @param  list<int>  $porMes  pedidos entregados en cada tramo
     * @return list<int>
     */
    private function tramos(array $porMes): array
    {
        $tramos = [];

        foreach ($porMes as $tramo => $cuantos) {
            $tramos = [...$tramos, ...array_fill(0, $cuantos, $tramo)];
        }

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
                creado: $plaza->momentoLaboral($hueco['creadoHace'], $azar),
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
     * Si el total no llega a la compra mínima, el primer renglón crece hasta alcanzarla.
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
                * ($afinidad === null ? 1 : ($afinidad[$nombre] ?? 0.1));
        }

        $renglones = [];

        for ($i = (int) $azar->ponderado([1 => 78, 2 => 17, 3 => 5]); $i > 0 && $pesos !== []; $i--) {
            $nombre = (string) $azar->ponderado($pesos);
            unset($pesos[$nombre]);
            $renglones[] = $this->renglon($plaza, $plaza->servicios[$nombre], $cliente);
        }

        $total = static fn (array $renglones): int => array_sum(array_map(static fn (RenglonPlaneado $renglon): int => $renglon->totalCentavos(), $renglones));

        for ($vuelta = 0; $vuelta < 6 && $total($renglones) < self::COMPRA_MINIMA_CENTAVOS; $vuelta++) {
            $primero = $renglones[0];
            $faltan = self::COMPRA_MINIMA_CENTAVOS - ($total($renglones) - $primero->totalCentavos());
            $cantidad = $this->redondear(max($primero->cantidad + 1, (int) ceil($faltan / max(1, $primero->precioAplicadoCentavos()))), true);
            $renglones[0] = $this->renglon($plaza, $primero->servicio, $cliente, $cantidad);
        }

        return $renglones;
    }

    private function renglon(Plaza $plaza, ServicioDelCatalogo $servicio, ClienteSembrado $cliente, ?int $cantidad = null): RenglonPlaneado
    {
        $azar = $plaza->azar;

        if ($cantidad === null) {
            $escala = (float) $plaza->sucursal->volumen['escala_de_cantidades'];
            $factor = self::FACTOR_DE_CANTIDAD[$cliente->tipo] ?? ($cliente->tipo === 'empresa' && ! $cliente->esDeCadena ? self::FACTOR_DE_NEGOCIO_CHICO : 1.0);
            $cantidad = max($servicio->minimo, $this->redondear((int) round($azar->enDeclive($servicio->cantidades, 0.4) * $escala * $factor)));
        }

        $catalogo = $servicio->precioPara($cantidad);
        $especial = $cliente->preciosEspeciales[$servicio->nombre] ?? null;

        // Un precio acordado solo se aplica si le conviene al cliente; fuera de eso, a veces se negocia uno puntual.
        if ($especial === null && $azar->chance(0.06)) {
            $especial = max(1, intdiv($catalogo * (100 - $azar->uno([5, 8, 10])), 100));
        }

        return new RenglonPlaneado(
            servicio: $servicio,
            descripcion: $azar->uno($servicio->descripciones),
            tecnicaDetalle: $servicio->detalle,
            cantidad: $cantidad,
            precioUnitarioCentavos: $catalogo,
            precioEspecialCentavos: $especial !== null && $especial < $catalogo ? $especial : null,
            especificacion: $servicio->valores,
            tallas: [],
        );
    }

    /**
     * Una cantidad de impresos «redonda»: de 1 en 1 hasta 19, de 5 en 5 hasta 49, de 10 en 10 hasta 199,
     * de 50 en 50 hasta 999, de 100 en 100 hasta 4,999 y de 500 en 500 de ahí en adelante.
     */
    private function redondear(int $cantidad, bool $haciaArriba = false): int
    {
        $paso = match (true) {
            $cantidad >= 5_000 => 500,
            $cantidad >= 1_000 => 100,
            $cantidad >= 200 => 50,
            $cantidad >= 50 => 10,
            $cantidad >= 20 => 5,
            default => 1,
        };
        $veces = $haciaArriba ? ceil($cantidad / $paso) : round($cantidad / $paso);

        return max($paso, (int) ($veces * $paso));
    }
}
