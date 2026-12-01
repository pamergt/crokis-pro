{{-- Mensaje de error debajo de un campo de los modales del panel. --}}
<span {{ $attributes->class('flex items-center gap-[6px] text-[11.5px] font-medium text-coral-fuerte') }}>
    <svg class="flex-none" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v4M12 16h.01"></path></svg>
    {{ $slot }}
</span>
