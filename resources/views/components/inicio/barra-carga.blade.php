{{--
    Barra de carga de una técnica. Sin `tecnica` dibuja la fila del skeleton
    («Calculando…»), que todavía no sabe qué técnicas tiene el taller.
--}}
@props(['tecnica' => null])

@php($alta = $tecnica?->estaAlta() ?? false)

<div class="flex flex-col gap-[7px]">
    <div class="flex items-center justify-between gap-[10px]">
        @if ($tecnica)
            <span class="text-[13px] font-medium text-tinta">{{ $tecnica->nombre }}</span>
        @else
            {{-- El espacio de ancho cero le da a la fila el alto de un renglón de texto real. --}}
            <span class="flex items-center w-[38%] text-[13px] font-medium before:content-['\200b']" aria-hidden="true">
                <span class="block flex-1 h-[13px] rounded-md bg-borde-tenue animate-pulso"></span>
            </span>
        @endif
        <span class="text-[12.5px] font-semibold {{ $alta ? 'text-ambar-fuerte' : 'text-primario' }}">{{ $tecnica ? $tecnica->porcentaje().'%' : '—' }}</span>
    </div>
    <span class="block w-full h-2 rounded-[99px] bg-borde-tenue overflow-hidden">
        @if ($tecnica)
            <span class="block h-full rounded-[99px] {{ $alta ? 'bg-ambar' : 'bg-primario' }}" style="width: {{ min(100, $tecnica->porcentaje()) }}%"></span>
        @endif
    </span>
    <span class="text-[12px] text-gris">
        @if ($tecnica)
            {{ number_format($tecnica->programadas) }} de {{ number_format($tecnica->capacidad) }} piezas programadas
        @else
            Calculando…
        @endif
    </span>
</div>
