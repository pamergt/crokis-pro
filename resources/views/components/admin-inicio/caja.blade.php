{{--
    Caja de una cifra del dashboard del panel: borde y fondo según el tono, y
    el color de la cifra (lo que la caja no pinta, lo hereda). Con `href` es un enlace.
    tono: TonoDelPanel (Neutro | Ambar | Coral | Exito)
--}}
@props(['tono', 'href' => null])

@php
    $clases = match ($tono) {
        \App\Enums\TonoDelPanel::Ambar => 'bg-[#FFFDF8] border-ambar-borde text-ambar-fuerte',
        \App\Enums\TonoDelPanel::Coral => 'bg-[#FFFAF8] border-coral-borde text-coral-fuerte',
        \App\Enums\TonoDelPanel::Exito => 'bg-superficie-clara border-exito-borde text-exito',
        default => 'bg-white border-borde text-tinta',
    };
    $etiqueta = $href ? 'a' : 'div';
@endphp

<{{ $etiqueta }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class([
    'min-w-0 flex flex-col border no-underline',
    $clases,
    'hover:border-primario hover:shadow-[0_3px_12px_rgba(14,116,128,.10)]' => $href,
]) }}>
    {{ $slot }}
</{{ $etiqueta }}>
