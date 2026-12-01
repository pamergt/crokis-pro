{{--
    Tarjeta de una sección del editor de servicios.
    `separacion`: espacio entre sus bloques (el diseño usa 14 o 16 px).
    `resaltada`: la de la vista previa, con fondo y borde teal.
--}}
@props(['titulo' => null, 'separacion' => 'gap-4', 'resaltada' => false])

<section {{ $attributes->class([
    'flex flex-col p-[18px] border rounded-2xl',
    $separacion,
    'border-borde' => ! $resaltada,
    'border-primario-linea bg-superficie-clara' => $resaltada,
]) }}>
    @if ($titulo)
        <h3 class="m-0 text-[15px] font-semibold">{{ $titulo }}</h3>
    @endif

    {{ $slot }}
</section>
