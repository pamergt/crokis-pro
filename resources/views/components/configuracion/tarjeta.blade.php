{{--
    Tarjeta de una sección de Configuración. `separacion` es el espacio
    entre sus bloques (el diseño usa 16, 15 o 14 px según la tarjeta).
--}}
@props(['titulo' => null, 'separacion' => 'gap-4'])

<section {{ $attributes->class(['flex flex-col p-[18px] border border-borde rounded-2xl', $separacion]) }}>
    @if ($titulo)
        <h2 class="m-0 text-[15.5px] font-semibold">{{ $titulo }}</h2>
    @endif

    {{ $slot }}
</section>
