{{--
    Estado de un taller (o de una persona del equipo) como píldora de fondo tenue.

    <x-admin-talleres.pildora :estado="$taller->estado" punto class="px-[9px] py-1 text-[11.5px]" />

    `estado` es un EstadoTaller o un EstadoMembresia. Con `punto` lleva el punto de color.
--}}
@props(['estado', 'punto' => false])

@php
    // Clases de la píldora y del punto, por valor del estado.
    [$pildora, $color] = match ($estado->value) {
        'activo' => ['bg-exito-suave text-exito', 'bg-exito'],
        'pendiente' => ['bg-ambar-suave text-ambar-fuerte', 'bg-ambar'],
        'suspendido' => ['bg-coral-suave text-coral-fuerte', 'bg-coral'],
        default => ['bg-superficie text-gris', 'bg-gris-suave'],
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-[6px] rounded-full font-semibold whitespace-nowrap', $pildora]) }}>
    @if ($punto)
        <span class="size-[6px] flex-none rounded-full {{ $color }}"></span>
    @endif
    {{ $slot->isEmpty() ? $estado->etiqueta() : $slot }}
</span>
