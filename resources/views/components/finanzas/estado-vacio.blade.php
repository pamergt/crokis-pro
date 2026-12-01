{{--
    Estado vacío de Finanzas: todavía no hay ningún cobro registrado. Quien puede
    registrar pagos ve «Registrar el primer pago»; si ni siquiera hay pedidos que
    cobrar, la salida es crear uno (si su rol lo permite).
--}}
@props(['puedeRegistrar' => false, 'hayPedidos' => false, 'puedeCrearPedidos' => false])

<div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
    <div class="relative size-28 flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <svg class="relative" width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19V6h16v13z"></path><path d="M8 15v-4M12 15V9M16 15v-2"></path></svg>
    </div>
    <div class="flex flex-col gap-2 max-w-[450px]">
        <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">Todavía no registrás cobros</h2>
        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">Cuando anotés el anticipo o el pago de un pedido, acá vas a ver cuánto entró, cuánto te deben y de quién es cada saldo.</p>
    </div>
    @if ($puedeRegistrar && $hayPedidos)
        <button type="button" wire:click="abrirCobro"
                class="min-h-12 px-[22px] bg-primario text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08]">Registrar el primer pago</button>
    @elseif (! $hayPedidos && $puedeCrearPedidos)
        <a href="{{ route('taller.pedidos.crear') }}"
           class="inline-flex items-center justify-center min-h-12 px-[22px] bg-primario text-white hover:text-white rounded-[10px] text-[15px] font-semibold no-underline shadow-boton hover:brightness-[1.08]">Creá tu primer pedido</a>
    @endif
</div>
