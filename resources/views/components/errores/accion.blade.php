{{--
    Botón de una página de estado o de error: 50px de alto, ancho completo en
    móvil. Con `href` es un enlace; sin él, un botón (por ejemplo, de un form).
    variante: primario | secundario
--}}
@props(['variante' => 'primario', 'href' => null, 'type' => 'button'])

@php
    $clases = 'min-h-[50px] w-full lg:w-auto px-[26px] box-border flex items-center justify-center rounded-[10px] text-[15.5px] font-semibold no-underline '
        .($variante === 'primario'
            ? 'bg-primario text-white hover:text-white border-0 shadow-boton transition-[filter,transform] duration-[140ms] ease-out hover:brightness-[1.08] hover:-translate-y-px active:translate-y-0'
            : 'bg-white text-primario hover:text-primario border-[1.5px] border-primario transition-[background-color] duration-[140ms] ease-out hover:bg-superficie');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($clases) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($clases) }}>{{ $slot }}</button>
@endif
