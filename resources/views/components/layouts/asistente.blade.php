{{--
    Marco del asistente de alta del taller: pantalla completa, sin el shell
    del workspace. Cada pantalla (bienvenida, paso, cierre) dibuja el suyo.
--}}
@props(['titulo' => null])

<x-layouts.base :titulo="$titulo">
    {{-- `leading-[normal]`: los prototipos no fijan interlineado; así coincide al píxel. --}}
    <div class="w-full h-dvh flex overflow-hidden bg-white leading-[normal]">
        {{ $slot }}
    </div>
</x-layouts.base>
