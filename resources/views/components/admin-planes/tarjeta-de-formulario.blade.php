{{--
    Tarjeta de las pantallas de crear o editar. `resaltada` es la de la vista
    previa (borde y fondo turquesa); `gap` es el espacio entre sus partes.
--}}
@props(['resaltada' => false, 'gap' => 'gap-[13px]'])

<div {{ $attributes->class(['min-w-0 flex flex-col p-4 border rounded-[13px]', $gap, $resaltada ? 'border-primario-linea bg-superficie-clara' : 'border-borde bg-white']) }}>
    {{ $slot }}
</div>
