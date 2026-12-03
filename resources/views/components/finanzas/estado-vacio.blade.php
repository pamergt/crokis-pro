{{--
    Estado vacío de Finanzas: todavía no hay nada registrado. Quien puede registrar ve el botón de `accion`.
    Sin cambiar nada es el de los cobros («Registrar el primer pago»); la vista de gastos pasa su texto,
    su acción y los trazos de su ícono (dibujan en un viewBox de 24).
--}}
@props([
    'puedeRegistrar' => false,
    'titulo' => 'Todavía no registrás cobros',
    'texto' => 'Cuando anotés el anticipo o el pago de un pedido, acá vas a ver cuánto entró, cuánto te deben y de quién es cada saldo.',
    'accion' => 'abrirCobro',
    'boton' => 'Registrar el primer pago',
    'trazos' => ['M4 19V6h16v13z', 'M8 15v-4M12 15V9M16 15v-2'],
])

<div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
    <div class="relative size-28 flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <svg class="relative" width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            @foreach ($trazos as $d)
                <path d="{{ $d }}"></path>
            @endforeach
        </svg>
    </div>
    <div class="flex flex-col gap-2 max-w-[450px]">
        <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">{{ $texto }}</p>
    </div>
    @if ($puedeRegistrar)
        <button type="button" wire:click="{{ $accion }}"
                class="min-h-12 px-[22px] bg-primario text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08]">{{ $boton }}</button>
    @endif
</div>
