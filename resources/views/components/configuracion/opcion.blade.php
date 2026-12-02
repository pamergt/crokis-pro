{{--
    Opción de un grupo de botones de radio de Configuración: tarjeta con el círculo del diseño,
    que se pinta cuando está elegida. El contenido va en el slot.
    `modelo` es la propiedad Livewire que se actualiza al elegirla (`wire:model.live`).

    <x-configuracion.opcion nombre="cf-plan" modelo="planElegido" valor="uuid" :seleccionada="$elegida">…</x-configuracion.opcion>
--}}
@props(['nombre', 'modelo', 'valor', 'seleccionada' => false, 'bloqueada' => false])

<label class="group/opcion relative flex items-start gap-[11px] px-[14px] py-[13px] rounded-[11px] border-[1.5px] bg-white border-borde cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60 has-[:disabled]:hover:border-borde">
    <input type="radio" name="{{ $nombre }}" wire:model.live="{{ $modelo }}" value="{{ $valor }}" @checked($seleccionada) @disabled($bloqueada) class="sr-only">
    <span class="size-[22px] flex-none mt-0.5 rounded-full border-2 border-primario-borde bg-white flex items-center justify-center group-has-[:checked]/opcion:border-primario">
        <span class="size-2 rounded-full bg-transparent group-has-[:checked]/opcion:bg-primario"></span>
    </span>
    <span {{ $attributes->class('flex-1 min-w-0 flex flex-col gap-0.5') }}>{{ $slot }}</span>
</label>
