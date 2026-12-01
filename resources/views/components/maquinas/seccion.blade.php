{{--
    Tarjeta de una sección del editor: título, ayuda opcional y el contenido.
    destacada: borde y fondo teñidos (la de «Qué habilita esta máquina»).
    compacta:  ayuda de 12 px en vez de 12.5 y menos aire entre bloques.
    separacion: espacio entre los bloques del contenido.
--}}
@props(['titulo', 'ayuda' => null, 'destacada' => false, 'compacta' => false, 'separacion' => 'gap-4'])

<section {{ $attributes->class([
    'flex flex-col p-[18px] border rounded-2xl '.$separacion,
    'border-primario-linea bg-superficie-clara' => $destacada,
    'border-borde' => ! $destacada,
]) }}>
    @if ($ayuda)
        <div class="flex flex-col gap-[3px]">
            <h3 class="m-0 text-[15px] font-semibold">{{ $titulo }}</h3>
            <p class="m-0 leading-[1.45] text-gris {{ $compacta ? 'text-[12px]' : 'text-[12.5px]' }}">{{ $ayuda }}</p>
        </div>
    @else
        <h3 class="m-0 text-[15px] font-semibold">{{ $titulo }}</h3>
    @endif
    {{ $slot }}
</section>
