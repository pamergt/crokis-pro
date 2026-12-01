{{--
    Píldora del estado de un pedido en el historial del cliente: sin punto, con el nombre corto
    del diseño («Aprobado», «Entregado»). Los colores salen del enum, salvo «Entregado», que
    en Clientes va en gris.
--}}
@props(['estado'])

@php
    $colores = $estado->colores();
    $entregado = $estado === \App\Enums\EstadoPedido::EntregadoEnTaller;
    $etiqueta = match ($estado) {
        \App\Enums\EstadoPedido::Aprobado => 'Aprobado',
        \App\Enums\EstadoPedido::EntregadoEnTaller => 'Entregado',
        default => $estado->etiqueta(),
    };
@endphp

<x-pildora :bg="$entregado ? '#F4F8F8' : $colores['bg']" :fg="$entregado ? '#3F5B60' : $colores['fg']" class="flex-none text-[11.5px]!">{{ $etiqueta }}</x-pildora>
