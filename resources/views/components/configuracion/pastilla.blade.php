{{--
    Opción en forma de pastilla: un radio o una casilla de verdad, oculto
    dentro de su etiqueta. El estado marcado se dibuja con CSS (`:checked`),
    así responde al instante y se maneja con el teclado.
    tamano: radio (radios de entrega) | zona (zonas de cobertura) | plantilla (plantillas de mensajes)
    <x-configuracion.pastilla tipo="radio" wire:model="radioEntrega" value="15">15 km</x-configuracion.pastilla>
--}}
@props(['tamano' => 'radio', 'tipo' => 'radio'])

@php
    $medidas = [
        'radio' => 'min-h-10 px-[14px] text-[13px]',
        'zona' => 'min-h-[38px] px-[13px] text-[12.5px]',
        'plantilla' => 'min-h-10 px-[13px] text-[12.5px]',
    ][$tamano];
@endphp

<label class="relative inline-flex items-center gap-2 border-[1.5px] rounded-full bg-white border-borde text-tinta font-normal cursor-pointer
              has-[:enabled]:hover:border-primario has-[:disabled]:cursor-not-allowed
              has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:checked]:text-primario has-[:checked]:font-semibold
              has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario
              {{ $medidas }}">
    <input type="{{ $tipo }}" {{ $attributes->class('sr-only') }}>
    {{ $slot }}
</label>
