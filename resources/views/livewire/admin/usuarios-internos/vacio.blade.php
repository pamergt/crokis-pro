{{-- Estado vacío: en el panel solo está quien lo mira. --}}
<div class="flex flex-col items-center gap-[18px] px-6 py-[54px] border border-borde rounded-2xl bg-white text-center">
    <div class="relative size-[104px] flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <x-icono nombre="internos" tamano="46" trazo="1.7" class="relative text-primario" />
    </div>
    <div class="flex flex-col gap-2 max-w-[430px]">
        <h2 class="m-0 text-[22px] font-semibold tracking-[-.01em]">Sos el único en el panel</h2>
        <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">Invitá al resto del equipo de Crokis para que puedan dar de alta talleres y atender los tickets de soporte.</p>
    </div>
    @if ($puedeGestionar)
        <button type="button" wire:click="abrirInvitacion"
                class="min-h-[46px] px-5 bg-primario text-white border-0 rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08]">Invitar al primero</button>
    @endif
</div>
