{{--
    Píldora del estado de un ticket (Abierto, En progreso, Resuelto). Los colores
    salen del enum, por eso van en `style`.

    <x-admin-soporte.estado :estado="$ticket->estado" />

    variante: fila (con punto, en la tabla) | detalle (con punto, bajo el título) |
              tarjeta (sin punto, en móvil) | mini (sin punto, en «Otros tickets»)
--}}
@props(['estado', 'variante' => 'fila'])

@php
    $colores = $estado->colores();
    $conPunto = in_array($variante, ['fila', 'detalle'], true);
@endphp

<span {{ $attributes->class([
    'inline-flex items-center rounded-full font-semibold whitespace-nowrap',
    'gap-[6px] px-[9px] py-1 text-[11.5px]' => $variante === 'fila',
    'gap-[6px] px-[10px] py-1 text-[11.5px]' => $variante === 'detalle',
    'px-[9px] py-[3px] text-[11px]' => $variante === 'tarjeta',
    'px-[7px] py-0.5 text-[10.5px]' => $variante === 'mini',
]) }} style="background:{{ $colores['bg'] }};color:{{ $colores['fg'] }}">
    @if ($conPunto)
        <span class="size-[6px] rounded-full" style="background:{{ $colores['punto'] }}"></span>
    @endif
    {{ $estado->etiqueta() }}
</span>
