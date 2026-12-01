{{--
    Dinero de las pantallas de crear o editar: «Q» fija a la izquierda y el
    monto con la máscara «centavos primero» (se escribe 1 y muestra 0.01; 15000
    muestra 150.00). Está ligado a una propiedad entera en centavos de Livewire,
    y la vista previa se actualiza mientras se escribe.
--}}
@props(['id', 'modelo', 'error' => false, 'bloqueado' => false])

<div class="relative flex items-center" x-data="dinero($wire.$entangle('{{ $modelo }}').live, 99999999)">
    <span class="absolute left-3 text-[13.5px] font-medium text-gris pointer-events-none">Q</span>
    <input id="{{ $id }}" type="text" inputmode="numeric" autocomplete="off" placeholder="0.00"
           x-bind:value="centavos ? texto.slice(2) : ''" x-on:input="escribir($event); $event.target.value = centavos ? texto.slice(2) : ''" @readonly($bloqueado)
           aria-invalid="{{ $error ? 'true' : 'false' }}" @if ($error) aria-describedby="{{ $id }}-error" @endif
           class="w-full h-[42px] box-border pl-[30px] pr-3 text-[14px] font-medium tabular-nums text-tinta bg-white border-[1.5px] rounded-[9px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco read-only:bg-superficie-clara read-only:text-tinta-suave {{ $error ? 'border-error' : 'border-borde' }}">
</div>
