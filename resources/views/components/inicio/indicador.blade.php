{{--
    Tarjeta de indicador de Inicio. El slot es la nota bajo la cifra y `tono`
    su color: exito | aviso | neutro. Con `cargando` dibuja el skeleton.
--}}
@props(['etiqueta', 'icono', 'valor' => null, 'tono' => 'neutro', 'cargando' => false])

@php
    $tonos = ['exito' => 'text-exito', 'aviso' => 'text-ambar-fuerte', 'neutro' => 'text-gris'];
@endphp

<div class="min-w-0 flex flex-col gap-3 p-4 border border-borde rounded-[14px] bg-white">
    <div class="flex items-center justify-between gap-[10px]">
        <span class="text-[12.5px] font-medium text-gris leading-[1.35]">{{ $etiqueta }}</span>
        <span class="size-[30px] flex-none rounded-[9px] bg-superficie flex items-center justify-center text-primario">
            <x-icono :nombre="$icono" tamano="16" trazo="1.9" />
        </span>
    </div>

    @if ($cargando)
        <span class="block w-[70%] h-[30px] rounded-lg bg-borde-tenue animate-pulso"></span>
    @else
        <div class="flex flex-col gap-[5px] min-w-0">
            <span class="text-[length:clamp(21px,5.6vw,25px)] lg:text-[length:clamp(21px,2vw,28px)] font-semibold tracking-[-.02em] leading-[1.1] text-tinta wrap-anywhere">{{ $valor }}</span>
            <span class="text-[12.5px] font-medium leading-[1.35] text-pretty {{ $tonos[$tono] }}">{{ $slot }}</span>
        </div>
    @endif
</div>
