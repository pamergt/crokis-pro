{{-- La búsqueda no encontró nada. `consulta` vacío: el tema elegido no tiene preguntas. --}}
@props(['consulta' => ''])

<div class="flex flex-col items-center gap-4 px-6 py-[46px] border border-borde rounded-2xl bg-superficie-clara text-center">
    <span class="size-[88px] rounded-full bg-superficie flex items-center justify-center">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
    </span>
    <div class="flex flex-col gap-[7px] max-w-[430px]">
        @if (filled($consulta))
            <h2 class="m-0 text-[19px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">No encontramos nada sobre "{{ $consulta }}"</h2>
            <p class="m-0 text-[14px] leading-[1.6] text-gris text-pretty">Probá con otra palabra, o escribinos y te contestamos con la respuesta a tu caso.</p>
        @else
            <h2 class="m-0 text-[19px] font-semibold tracking-[-.01em]">Todavía no hay preguntas en este tema</h2>
            <p class="m-0 text-[14px] leading-[1.6] text-gris text-pretty">Mirá las otras o escribinos y te contestamos con la respuesta a tu caso.</p>
        @endif
    </div>
    <button type="button" wire:click="verTodas"
            class="min-h-11 px-[18px] bg-white text-primario border-[1.5px] border-primario rounded-[10px] text-[14px] font-semibold hover:bg-primario-suave">Ver todas las preguntas</button>
</div>
