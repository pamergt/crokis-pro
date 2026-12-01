{{--
    Barra de existencia: cuánto del doble del punto de reorden hay. El ancho
    sale de los datos, por eso va en `style`; el color y el fondo, por clase.
    <x-inventario.barra :porcentaje="62" color="bg-exito" />
--}}
@props(['porcentaje', 'color', 'alto' => 'h-[6px]', 'fondo' => 'bg-[#E7EFEF]'])

<span {{ $attributes->class("block {$alto} rounded-full {$fondo} overflow-hidden") }} aria-hidden="true">
    <span class="block h-full rounded-full {{ $color }}" style="width:{{ $porcentaje }}%"></span>
</span>
