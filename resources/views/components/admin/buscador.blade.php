{{--
    Buscador de la topbar del panel. No filtra nada por sí mismo: avisa a la
    pantalla con el evento de ventana `shell-buscar` ({ texto }), y cada
    pantalla decide qué busca.
--}}
@props(['placeholder', 'etiqueta' => null])

<svg class="absolute left-3 pointer-events-none text-gris" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
<input type="text" placeholder="{{ $placeholder }}" aria-label="{{ $etiqueta ?? $placeholder }}" autocomplete="off" enterkeyhint="search"
       x-data x-on:input.debounce.250ms="$dispatch('shell-buscar', { texto: $el.value })"
       class="w-full h-10 pl-9 pr-3 text-[13.5px] text-tinta bg-superficie-clara border-[1.5px] border-borde rounded-[9px] outline-none placeholder:text-[#757575] focus:border-primario focus:bg-white focus:shadow-foco">
