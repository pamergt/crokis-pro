{{--
    Botón del diseño.
    variante: primario | secundario (borde teal) | neutro (borde gris) | peligro
    tamano:   grande (50px, acceso) | mediano (46px) | chico (40px)
    Con `href` se dibuja como enlace. `cargando` muestra el spinner y lo deshabilita.
--}}
@props([
    'variante' => 'primario',
    'tamano' => 'mediano',
    'href' => null,
    'type' => 'button',
    'cargando' => false,
    'ancho' => false,
])

@php
    $base = 'inline-flex items-center justify-center gap-[9px] rounded-[10px] font-semibold no-underline box-border '
        .'transition-[filter,transform,background-color,border-color] duration-[140ms] ease-out active:translate-y-0 '
        .'disabled:cursor-not-allowed';

    $tamanos = [
        'grande' => 'min-h-[50px] px-[22px] text-[15.5px] gap-[10px]',
        'mediano' => 'min-h-[46px] px-5 text-[14.5px]',
        'chico' => 'min-h-[40px] px-4 text-[13.5px]',
    ];

    $variantes = [
        'primario' => 'bg-primario text-white hover:text-white border-0 shadow-boton hover:brightness-[1.08] hover:-translate-y-px '
            .'disabled:bg-primario-inactivo disabled:shadow-none disabled:hover:brightness-100 disabled:hover:translate-y-0',
        'secundario' => 'bg-white text-primario border-[1.5px] border-primario hover:bg-superficie disabled:opacity-60',
        'neutro' => 'bg-white text-tinta hover:text-tinta border-[1.5px] border-borde hover:border-primario disabled:opacity-60',
        'peligro' => 'bg-white text-error hover:text-error border-[1.5px] border-error-borde hover:bg-error-suave disabled:opacity-60',
    ];

    $clases = $base.' '.$tamanos[$tamano].' '.$variantes[$variante].($ancho ? ' w-full' : '');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($clases) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($clases) }} @disabled($cargando)>
        @if ($cargando)
            <span class="block size-[17px] rounded-full border-[2.5px] border-white/35 border-t-white animate-girar"></span>
        @endif
        {{ $slot }}
    </button>
@endif
