{{--
    Píldora de estado de las tablas de Planes (cupones y suscripciones): punto
    y texto de 11 px. Los colores salen de un enum, por eso van en `style`.
--}}
@props(['colores'])

<span {{ $attributes->class('inline-flex items-center gap-[5px] px-[9px] py-[3px] rounded-full text-[11px] font-semibold whitespace-nowrap') }}
      style="background: {{ $colores['bg'] }}; color: {{ $colores['fg'] }}">
    <span class="size-[6px] rounded-full" style="background: {{ $colores['punto'] }}"></span>
    {{ $slot }}
</span>
