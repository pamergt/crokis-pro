{{--
    Tarjeta de un envío en el tablero de Entregas. Abrirla (clic o Enter) abre
    el panel «Envío». Con `arrastrable` se puede arrastrar a otra fase y además
    trae un selector de fase para el teclado, que se ve al enfocarlo.

    <x-entregas.tarjeta :tarjeta="$tarjeta" :fases="$fases" arrastrable :revision="$revision" />
--}}
@props(['tarjeta', 'fases', 'arrastrable' => false, 'revision' => 0])

@php
    $modo = $tarjeta->modo->colores();
@endphp

<div @if ($arrastrable) data-tarjeta="{{ $tarjeta->pedido }}" @endif
     style="--modo: {{ $modo['punto'] }}"
     {{ $attributes->class([
         'flex flex-col bg-white border border-l-[3px] border-l-[color:var(--modo)] rounded-[11px] shadow-[0_1px_3px_rgba(18,51,58,.06)]',
         'hover:border-primario hover:shadow-[0_4px_14px_color-mix(in_srgb,var(--color-primario)_12%,transparent)]',
         $tarjeta->atrasada ? 'border-error-borde' : 'border-borde',
         $arrastrable ? 'cursor-grab' : '',
     ]) }}>
    <button type="button" wire:click="$dispatch('abrir-envio', { pedido: '{{ $tarjeta->pedido }}' })"
            class="flex flex-col gap-2 w-full p-[11px] rounded-[11px] text-left bg-transparent border-0 cursor-[inherit]">
        <span class="flex items-center justify-between gap-[6px]">
            <span class="text-[11px] font-semibold text-primario tabular-nums">{{ $tarjeta->numero }}</span>
            <span class="text-[11px] font-semibold tabular-nums {{ $tarjeta->atrasada ? 'text-coral-fuerte' : 'text-gris' }}">{{ $tarjeta->llega }}</span>
        </span>
        <span class="text-[13px] font-semibold text-tinta leading-[1.3]">{{ $tarjeta->cliente }}</span>
        <span class="text-[11.5px] text-gris leading-[1.35]">{{ $tarjeta->destino ?: 'Sin dirección registrada' }}</span>
        <span class="flex items-center gap-[6px] flex-wrap pt-2 border-t border-borde-suave">
            <x-pildora :bg="$modo['bg']" :fg="$modo['fg']" tamano="chico" class="px-2! text-[10.5px]!">{{ $tarjeta->transportista }}</x-pildora>
            @if (filled($tarjeta->guia))
                <span class="text-[11px] text-gris tabular-nums">{{ $tarjeta->guia }}</span>
            @elseif ($tarjeta->sinGuia())
                <span class="text-[11px] font-medium text-ambar-fuerte">Sin guía</span>
            @endif
        </span>
    </button>

    @if ($arrastrable)
        <select wire:key="fase-{{ $tarjeta->pedido }}-{{ $tarjeta->fase->value }}-{{ $revision }}"
                aria-label="Fase del envío de {{ $tarjeta->numero }}"
                wire:change="mover('{{ $tarjeta->pedido }}', $event.target.value)"
                class="sr-only focus:not-sr-only focus:h-10! focus:mx-[11px]! focus:mb-[11px]! box-border px-[10px] text-[13px] text-tinta bg-white border-[1.5px] border-borde rounded-[9px] outline-none focus:border-primario">
            @foreach ($fases as $fase)
                <option value="{{ $fase->value }}" @selected($fase === $tarjeta->fase)>{{ $fase->etiqueta() }}</option>
            @endforeach
        </select>
    @endif
</div>
