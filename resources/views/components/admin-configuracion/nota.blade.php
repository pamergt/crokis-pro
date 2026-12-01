{{-- Nota informativa de la lista (teal tenue, con ícono de información). --}}
<div {{ $attributes->class('flex items-start gap-[10px] px-[14px] py-3 rounded-[11px] bg-primario-suave border border-primario-linea') }}>
    <svg class="flex-none mt-px" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
    <span class="flex-1 min-w-0 text-[12px] leading-[1.5] text-primario-fuerte text-pretty">{{ $slot }}</span>
</div>
