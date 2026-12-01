{{--
    Control de texto de 42 px de las pantallas de crear o editar. `error` marca el
    borde en rojo. Lleva el resto de atributos (id, wire:model, placeholder…).
--}}
@props(['error' => false, 'type' => 'text'])

<input type="{{ $type }}" aria-invalid="{{ $error ? 'true' : 'false' }}" @if ($error) aria-describedby="{{ $attributes->get('id') }}-error" @endif
       {{ $attributes->class([
           'w-full h-[42px] box-border px-3 text-[14px] text-tinta bg-white border-[1.5px] rounded-[9px] outline-none',
           'placeholder:text-[#757575] focus:border-primario focus:shadow-foco read-only:bg-superficie-clara read-only:text-tinta-suave',
           $error ? 'border-error' : 'border-borde',
       ]) }}>
