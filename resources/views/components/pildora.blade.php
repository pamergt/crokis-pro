{{--
    Píldora de estado del diseño: fondo tenue, texto oscuro y, opcionalmente, un punto.
    Los colores salen de datos (un enum con `colores()`), por eso van en `style`.

    <x-pildora :bg="$estado->colores()['bg']" :fg="$estado->colores()['fg']" :punto="$estado->colores()['punto']">Recibido</x-pildora>

    tamano: normal (12px) | chico (11.5px). Para otras medidas, pasá `class`.
--}}
@props(['bg', 'fg', 'punto' => null, 'tamano' => 'normal'])

<span {{ $attributes->class([
    'inline-flex items-center gap-[6px] rounded-full font-semibold whitespace-nowrap leading-[normal]',
    'px-[10px] py-1 text-[12px]' => $tamano === 'normal',
    'px-[9px] py-[3px] text-[11.5px]' => $tamano === 'chico',
]) }} style="background:{{ $bg }};color:{{ $fg }}">
    @if ($punto)
        <span class="size-[6px] flex-none rounded-full" style="background:{{ $punto }}"></span>
    @endif
    {{ $slot }}
</span>
