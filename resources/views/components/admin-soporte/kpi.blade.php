{{--
    Número de arriba de la bandeja: etiqueta, cifra grande y una línea de apoyo.
    tono: coral | ambar | exito | neutro. `alerta` pinta la cifra de coral en el tono neutro.
--}}
@props(['etiqueta', 'valor', 'detalle', 'tono' => 'neutro', 'alerta' => false])

@php
    $caja = [
        'coral' => 'border-coral-borde bg-[#FFFAF8]',
        'ambar' => 'border-ambar-borde bg-[#FFFDF8]',
        'exito' => 'border-exito-borde bg-white',
        'neutro' => 'border-borde bg-white',
    ][$tono];

    $cifra = match (true) {
        $tono === 'coral', $alerta => 'text-coral-fuerte',
        $tono === 'ambar' => 'text-ambar-fuerte',
        $tono === 'exito' => 'text-exito',
        default => 'text-tinta',
    };
@endphp

<div class="min-w-0 flex flex-col gap-[3px] px-[14px] py-[13px] border rounded-xl {{ $caja }}">
    <span class="text-[11.5px] text-tinta-suave">{{ $etiqueta }}</span>
    <span class="text-[22px] font-bold tabular-nums leading-[1.1] {{ $cifra }}">{{ $valor }}</span>
    <span class="text-[11px] leading-[1.4] text-gris text-pretty">{{ $detalle }}</span>
</div>
