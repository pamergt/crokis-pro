{{-- Tarjeta blanca de la ficha de un taller: título opcional y contenido en columna. --}}
@props(['titulo' => null, 'separacion' => 'gap-3'])

<section {{ $attributes->class('flex flex-col p-[17px] border rounded-[14px] '.$separacion) }}>
    @if ($titulo)
        <h3 class="m-0 text-[14.5px] font-semibold">{{ $titulo }}</h3>
    @endif
    {{ $slot }}
</section>
