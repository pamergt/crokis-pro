{{--
    Píldora de la prioridad de un ticket. Sin contenido, dice «Alta», «Media» o
    «Baja»; en el detalle va con su texto: «Prioridad alta».

    <x-admin-soporte.prioridad :prioridad="$ticket->prioridad" />
--}}
@props(['prioridad'])

@php($colores = $prioridad->colores())

<span {{ $attributes->class('inline-block px-[9px] py-[3px] rounded-full text-[11px] font-semibold whitespace-nowrap') }}
      style="background:{{ $colores['bg'] }};color:{{ $colores['fg'] }}">{{ $slot->isEmpty() ? $prioridad->etiqueta() : $slot }}</span>
