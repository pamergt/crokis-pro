{{--
    Cifra del grupo en la franja de totales: la tarjeta de indicador de Inicio.
    El slot es la nota bajo la cifra y `tono` su color: exito | aviso | peligro | neutro.
    Sin valor (ninguna sucursal se la muestra a la persona) dibuja una raya.
--}}
@props(['etiqueta', 'icono', 'valor' => null, 'tono' => 'neutro'])

@php
    $tonos = ['exito' => 'text-exito', 'aviso' => 'text-ambar-fuerte', 'peligro' => 'text-error', 'neutro' => 'text-gris'];
@endphp

<div class="min-w-0 flex flex-col gap-3 p-4 border border-borde rounded-[14px] bg-white">
    <div class="flex items-center justify-between gap-[10px] min-h-[34px]">
        <span class="text-[12.5px] font-medium text-gris leading-[1.35]">{{ $etiqueta }}</span>
        <span class="size-[30px] flex-none rounded-[9px] bg-superficie flex items-center justify-center text-primario">
            <x-icono :nombre="$icono" tamano="16" trazo="1.9" />
        </span>
    </div>

    <div class="flex flex-col gap-[5px] min-w-0">
        <span class="text-[length:clamp(21px,5.6vw,25px)] lg:text-[length:clamp(21px,2vw,28px)] font-semibold tracking-[-.02em] leading-[1.1] tabular-nums wrap-anywhere {{ $valor === null ? 'text-gris-suave' : 'text-tinta' }}">{{ $valor ?? '—' }}</span>
        <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] font-medium leading-[1.35] text-pretty {{ $tonos[$tono] }}">{{ $slot }}</span>
    </div>
</div>
