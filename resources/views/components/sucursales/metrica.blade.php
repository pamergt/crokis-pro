{{--
    Una cifra de la tarjeta de una sucursal: etiqueta chica, valor y, bajo el valor, el slot
    (variación, barra o nota). Sin valor se lee «—», y `motivo` dice por qué (por defecto, el rol de la persona
    en esa sucursal no lo permite).
    `tono` colorea el valor: normal | peligro | aviso.
--}}
@props(['etiqueta', 'valor' => null, 'tono' => 'normal', 'motivo' => 'No disponible con tu rol en esta sucursal'])

@php
    $colores = ['normal' => 'text-tinta', 'peligro' => 'text-error', 'aviso' => 'text-ambar-fuerte'];
@endphp

<div class="min-w-0 flex flex-col gap-[5px]">
    <span class="text-[11.5px] text-gris">{{ $etiqueta }}</span>
    @if ($valor === null)
        <span class="text-[15px] font-semibold leading-[1.2] text-gris-suave" title="{{ $motivo }}">—<span class="sr-only">{{ $motivo }}</span></span>
    @else
        <span class="text-[15px] font-semibold leading-[1.2] tabular-nums whitespace-nowrap {{ $colores[$tono] }}">{{ $valor }}</span>
    @endif
    {{ $slot }}
</div>
