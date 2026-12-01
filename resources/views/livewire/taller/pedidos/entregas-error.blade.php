{{-- Entregas no pudo cargar el tablero: el mismo aviso de error que las otras pestañas de Pedidos. --}}
<div class="flex flex-col items-center gap-[18px] px-6 py-[52px] border border-error-borde rounded-2xl bg-[#FDFAFA] text-center leading-[normal]">
    <span class="size-14 rounded-full bg-error-suave flex items-center justify-center">
        <svg width="27" height="27" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><line x1="12" y1="8" x2="12" y2="13"></line><line x1="12" y1="16.5" x2="12.01" y2="16.5"></line></svg>
    </span>
    <div class="flex flex-col gap-2 max-w-[420px]">
        <h2 class="m-0 text-[22px] font-semibold tracking-[-.01em]">No pudimos cargar tus pedidos</h2>
        <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">Se cortó la conexión con el servidor. Tus pedidos están a salvo — volvé a intentar en un momento.</p>
    </div>
    <div class="flex flex-wrap justify-center gap-3">
        <x-boton wire:click="$refresh" class="shadow-none!">Volver a intentar</x-boton>
        <x-boton variante="secundario" :href="$urlAyuda">Contactar soporte</x-boton>
    </div>
</div>
