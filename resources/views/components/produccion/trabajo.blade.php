{{--
    Tarjeta de un trabajo de la agenda. `modo` «dia» es la del calendario (más
    compacta, cierra con la máquina) y «maquina» la de la vista por máquina
    (cierra con la técnica y el día). Con `opciones` se puede mover: se arrastra
    (tableroArrastrable) o se elige un día o una máquina con el teclado. Un
    trabajo atrasado lleva el acento y el borde en rojo.

    Cuando la persona es quien tiene a cargo la tarea, ofrece «Iniciar» o «Marcar terminada».
--}}
@props(['trabajo', 'modo' => 'dia', 'opciones' => null])

@use('App\Enums\EstadoDeProgramacion')

@php
    $arrastrable = $opciones !== null && $trabajo->sePuedeMover();
    $compacta = $modo === 'dia';
    $enMantenimiento = $trabajo->maquinaUuid !== null && ! $trabajo->maquinaDisponible;
@endphp

<div wire:key="trabajo-{{ $trabajo->uuid }}" @if ($arrastrable) data-tarjeta="{{ $trabajo->uuid }}" @endif
     class="flex flex-col bg-white border border-l-[3px] shadow-[0_1px_3px_rgba(18,51,58,.06)] hover:border-primario hover:shadow-[0_4px_14px_color-mix(in_srgb,var(--color-primario)_12%,transparent)] {{ $arrastrable ? 'cursor-grab' : '' }} {{ $compacta ? 'gap-[7px] p-[11px] rounded-[11px]' : 'gap-2 p-3 rounded-xl' }} {{ $trabajo->atrasado ? 'border-error-borde border-l-error' : 'border-borde border-l-primario' }}">
    <div class="flex items-center justify-between gap-[6px]">
        <a href="{{ route('taller.pedidos.detalle', $trabajo->pedido) }}" draggable="false"
           class="{{ $compacta ? 'text-[11px]' : 'text-[11.5px]' }} font-semibold text-primario tabular-nums no-underline">{{ $trabajo->numero }}</a>
        <span class="{{ $compacta ? 'text-[11px]' : 'text-[11.5px]' }} font-semibold text-tinta-suave tabular-nums">{{ $trabajo->horas }} h</span>
    </div>

    @if ($compacta)
        <span class="text-[13px] font-semibold text-tinta leading-[1.3]">{{ $trabajo->cliente }}</span>
        <span class="text-[11.5px] text-gris leading-[1.35]">{{ $trabajo->producto }}</span>
        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5">
            <span class="max-w-full text-[11.5px] overflow-hidden text-ellipsis whitespace-nowrap {{ $enMantenimiento ? 'text-ambar-fuerte' : 'text-gris' }}">{{ $trabajo->estacion }}@if ($enMantenimiento) · en mantenimiento @endif</span>
            @if ($trabajo->estado !== EstadoDeProgramacion::Pendiente)
                <span class="flex-none text-[10.5px] font-semibold {{ $trabajo->estado === EstadoDeProgramacion::Terminada ? 'text-exito-fuerte' : 'text-primario' }}">{{ $trabajo->estado->etiqueta() }}</span>
            @endif
        </div>
    @else
        <div class="flex flex-col gap-0.5">
            <span class="text-[13.5px] font-semibold text-tinta leading-[1.3]">{{ $trabajo->cliente }}</span>
            <span class="text-[12.5px] text-gris leading-[1.35]">{{ $trabajo->producto }}</span>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5 pt-2 border-t border-borde-suave">
            <span class="max-w-full text-[11.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $trabajo->tecnica }}</span>
            <span class="flex-none flex items-center gap-[6px]">
                @if ($trabajo->estado !== EstadoDeProgramacion::Pendiente)
                    <span class="text-[10.5px] font-semibold {{ $trabajo->estado === EstadoDeProgramacion::Terminada ? 'text-exito-fuerte' : 'text-primario' }}">{{ $trabajo->estado->etiqueta() }}</span>
                @endif
                <span class="text-[11.5px] font-medium {{ $trabajo->atrasado ? 'text-error' : 'text-gris' }}">{{ $trabajo->etiquetaDelDia() }}</span>
            </span>
        </div>
    @endif

    @if ($trabajo->puedeAvanzar)
        <button type="button" wire:click="{{ $trabajo->estado === EstadoDeProgramacion::EnCurso ? 'terminar' : 'iniciar' }}('{{ $trabajo->uuid }}')" wire:loading.attr="disabled"
                class="min-h-11 lg:min-h-9 bg-superficie text-primario rounded-lg text-[12.5px] font-semibold hover:bg-primario-suave">{{ $trabajo->estado->accion() }}</button>
    @endif

    @if ($arrastrable)
        <x-produccion.mover :uuid="$trabajo->uuid" :numero="$trabajo->numero" :$opciones />
    @endif
</div>
