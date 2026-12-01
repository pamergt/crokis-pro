{{--
    Búsqueda del centro de ayuda. Los atributos (wire:model…) pasan al <input>.
    <x-ayuda.buscador wire:model.live.debounce.300ms="consulta" />
--}}
<div class="relative flex items-center">
    <svg class="absolute left-[15px] pointer-events-none text-gris" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
    <input type="text" autocomplete="off" aria-label="Buscar en la ayuda"
           placeholder="¿Qué necesitás hacer? Ej. cambiar un precio, cobrar un anticipo"
           {{ $attributes->class('w-full h-[52px] box-border pl-11 pr-[15px] text-[15px] text-tinta bg-white border-[1.5px] border-borde rounded-xl outline-none transition-[border-color,box-shadow] duration-[140ms] ease-out placeholder:text-[#757575] focus:border-primario focus:shadow-foco') }}>
</div>
