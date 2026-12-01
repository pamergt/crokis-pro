{{--
    Tarjeta de una sección de Configuración del panel: título opcional y el
    contenido. `separacion` es el espacio entre sus bloques (13 px, o 11 en la lista de correos).
--}}
@props(['titulo' => null, 'separacion' => 'gap-[13px]'])

<section {{ $attributes->class(['flex flex-col p-4 border border-borde rounded-[13px] bg-white', $separacion]) }}>
    @if ($titulo)
        <h2 class="m-0 text-[14px] font-semibold">{{ $titulo }}</h2>
    @endif

    {{ $slot }}
</section>
