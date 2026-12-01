{{-- Mensaje de error bajo un campo del panel «Escribir a soporte»: ícono rojo y texto, como en <x-campo>. --}}
<div {{ $attributes->class('flex items-start gap-[6px]') }}>
    <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
    <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $slot }}</p>
</div>
