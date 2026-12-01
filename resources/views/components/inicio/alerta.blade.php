{{--
    Alerta de Inicio. tono: aviso (ámbar) | peligro (rojo) | info (teal).
    El slot es el texto; `accion` + `href` dibujan el enlace de abajo.
--}}
@props(['tono', 'icono', 'titulo', 'accion' => null, 'href' => null])

@php
    [$caja, $color] = [
        'aviso' => ['bg-ambar-suave border-[#F6DCA9]', 'text-ambar-fuerte'],
        'peligro' => ['bg-error-suave border-error-borde', 'text-error'],
        'info' => ['bg-superficie border-borde', 'text-primario'],
    ][$tono];
@endphp

<div class="flex items-start gap-3 px-4 py-[15px] border rounded-[14px] {{ $caja }}">
    <span class="size-8 flex-none rounded-[9px] bg-white flex items-center justify-center {{ $color }}">
        <x-icono :nombre="$icono" tamano="16" trazo="2" />
    </span>
    <div class="flex-1 min-w-0 flex flex-col gap-1">
        <span class="text-[13.5px] font-semibold {{ $color }}">{{ $titulo }}</span>
        <span class="text-[13px] leading-normal text-tinta-suave text-pretty">{{ $slot }}</span>
        @if ($accion && $href)
            <a href="{{ $href }}" class="w-fit mt-0.5 text-[13px] font-medium no-underline">{{ $accion }}</a>
        @endif
    </div>
</div>
