{{-- «‹ Volver a clientes»: enlace de regreso a la lista. El área táctil crece a 44 px sin mover nada. --}}
@props(['href'])

<a href="{{ $href }}" class="relative flex items-center gap-[7px] self-start p-0 text-[13px] font-medium text-primario no-underline before:absolute before:-inset-x-1 before:-inset-y-[15px] before:content-['']">
    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
    Volver a clientes
</a>
