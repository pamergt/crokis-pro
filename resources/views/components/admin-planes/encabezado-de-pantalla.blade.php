{{--
    Encabezado de las pantallas de crear o editar (plan, cupón): el enlace
    «Volver a…», el título y la frase que lo explica.
--}}
@props(['volver', 'accion', 'titulo', 'subtitulo'])

<div class="flex flex-col gap-[6px]">
    <button type="button" wire:click="{{ $accion }}"
            class="flex items-center gap-[6px] self-start bg-transparent border-0 p-0 min-h-[44px] -my-[13px] lg:min-h-0 lg:my-0 text-[12.5px] font-medium text-primario">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
        {{ $volver }}
    </button>
    <h2 class="m-0 text-[18px] lg:text-[21px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
    <p class="m-0 text-[13px] leading-[1.5] text-gris text-pretty">{{ $subtitulo }}</p>
</div>
