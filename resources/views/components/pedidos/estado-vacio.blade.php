{{-- Estado vacío de Pedidos: el taller todavía no tiene ninguno que esta persona pueda ver. --}}
@props(['puedeCrear' => false])

<div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
    <div class="relative size-28 flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <div class="absolute top-[14px] right-[18px] size-[11px] rounded-full bg-coral"></div>
        <svg class="relative" width="54" height="54" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14v13H5z"></path><path d="M9 7V4h6v3M9 12h6M9 16h4"></path></svg>
    </div>
    <div class="flex flex-col gap-2 max-w-[440px]">
        <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">Todavía no hay pedidos</h2>
        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">
            @if ($puedeCrear)
                Registrá el primero y acá vas a ver su avance, la fecha de entrega y en qué máquina va.
            @else
                Cuando haya pedidos para vos, los vas a ver acá con su avance y su fecha de entrega.
            @endif
        </p>
    </div>
    @if ($puedeCrear)
        <a href="{{ route('taller.pedidos.crear') }}"
           class="inline-flex items-center justify-center min-h-12 px-[22px] bg-primario text-white hover:text-white rounded-[10px] text-[15px] font-semibold no-underline shadow-boton hover:brightness-[1.08]">Creá tu primer pedido</a>
    @endif
</div>
