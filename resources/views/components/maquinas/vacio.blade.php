{{-- Estado vacío: el taller todavía no registró máquinas. --}}
@props(['puedeGestionar'])

<div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
    <div class="relative size-28 flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <x-icono nombre="maquinas" tamano="52" trazo="1.7" class="relative text-primario" />
    </div>
    <div class="flex flex-col gap-2 max-w-[450px]">
        <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">Todavía no registrás máquinas</h2>
        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">De tus máquinas sale todo lo demás: qué técnicas podés ofrecer, cuánto te cabe por semana y en qué estación cae cada pedido.</p>
    </div>
    @if ($puedeGestionar)
        <a href="{{ route('taller.maquinas.nueva') }}" wire:navigate
           class="flex items-center justify-center min-h-12 px-[22px] bg-primario text-white hover:text-white rounded-[10px] text-[15px] font-semibold no-underline shadow-boton hover:brightness-[1.08] transition-[filter] duration-[140ms] ease-out">Agregá tu primera máquina</a>
    @endif
</div>
