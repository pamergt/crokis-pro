{{--
    Un ticket de la bandeja en móvil. `$fila` llega resuelta desde el componente
    (ver SoporteBandeja::fila()). El borde izquierdo lleva el color de la prioridad.
--}}
@props(['fila'])

@php($estaSinAsignar = $fila['asignado'] === null)

<a href="{{ $fila['url'] }}" wire:navigate wire:key="tarjeta-{{ $fila['uuid'] }}"
   class="flex flex-col gap-[9px] p-[13px] border border-borde border-l-4 rounded-xl no-underline {{ $fila['sinAtender'] ? 'bg-[#FFFDFB]' : 'bg-white' }}"
   style="border-left-color:{{ $fila['prioridad']->colores()['barra'] }}">
    <span class="flex items-start justify-between gap-[10px]">
        <span class="min-w-0 flex flex-col gap-0.5">
            <span class="text-[11.5px] font-semibold text-primario tabular-nums">{{ $fila['numero'] }}</span>
            <span class="text-[14px] font-semibold text-tinta leading-[1.3]">{{ $fila['asunto'] }}</span>
            <span class="text-[12px] text-gris">{{ $fila['taller'] }}</span>
        </span>
        <x-admin-soporte.estado :estado="$fila['estado']" variante="tarjeta" class="flex-none" />
    </span>
    <span class="flex items-center justify-between gap-[10px] pt-[9px] border-t border-borde-suave">
        <span class="text-[11.5px] {{ $estaSinAsignar ? 'text-coral-fuerte' : 'text-tinta-suave' }}">{{ $fila['asignado'] ?? 'Sin asignar' }}</span>
        <span class="text-[11.5px] tabular-nums {{ $fila['viejo'] ? 'text-coral-fuerte' : 'text-gris' }}">{{ $fila['fecha'] }}</span>
    </span>
</a>
