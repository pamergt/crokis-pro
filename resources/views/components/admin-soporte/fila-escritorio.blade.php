{{--
    Fila de la tabla de la bandeja (escritorio). `$fila` llega resuelta desde
    el componente (ver SoporteBandeja::fila()). Las columnas son las de la cabecera.
--}}
@props(['fila', 'columnas'])

@php
    $prioridad = $fila['prioridad']->colores();
    $estaSinAsignar = $fila['asignado'] === null;
@endphp

<a href="{{ $fila['url'] }}" wire:navigate wire:key="fila-{{ $fila['uuid'] }}"
   class="min-w-[1010px] grid {{ $columnas }} gap-3 items-center px-4 py-[11px] border-b border-borde-suave no-underline hover:bg-superficie-clara {{ $fila['sinAtender'] ? 'bg-[#FFFDFB]' : 'bg-white' }}">
    <span class="flex items-center gap-2">
        <span class="w-[5px] h-[26px] flex-none rounded-full" style="background:{{ $prioridad['barra'] }}"></span>
        <span class="text-[12px] font-semibold text-primario tabular-nums">{{ $fila['numero'] }}</span>
    </span>

    <span class="min-w-0 flex flex-col gap-px">
        <span class="text-[13.5px] font-semibold text-tinta leading-[1.3] truncate">{{ $fila['asunto'] }}</span>
        <span class="text-[11.5px] text-gris truncate">{{ $fila['ultimo'] }}</span>
    </span>

    <span class="min-w-0 flex flex-col gap-px">
        <span class="text-[12.5px] text-tinta truncate">{{ $fila['taller'] }}</span>
        <span class="text-[11px] text-gris truncate">{{ $fila['autor'] }}</span>
    </span>

    <span class="flex justify-center">
        <x-admin-soporte.estado :estado="$fila['estado']" />
    </span>

    <span class="flex justify-center">
        <x-admin-soporte.prioridad :prioridad="$fila['prioridad']" />
    </span>

    <span class="flex items-center justify-end gap-2">
        @unless ($estaSinAsignar)
            <span class="size-6 flex-none rounded-full bg-primario-suave flex items-center justify-center text-[10px] font-semibold text-primario">{{ $fila['asignadoIniciales'] }}</span>
        @endunless
        <span class="min-w-0 flex flex-col gap-px items-end">
            <span class="text-[12px] whitespace-nowrap {{ $estaSinAsignar ? 'text-coral-fuerte' : 'text-tinta-suave' }}">{{ $fila['asignado'] ?? 'Sin asignar' }}</span>
            <span class="text-[11px] tabular-nums whitespace-nowrap {{ $fila['viejo'] ? 'text-coral-fuerte' : 'text-gris' }}">{{ $fila['fecha'] }}</span>
        </span>
    </span>
</a>
