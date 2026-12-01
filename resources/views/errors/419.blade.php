{{-- 419: el formulario se envió desde una página que ya había vencido. --}}
@php
    // Se vuelve a pedir la página del formulario (no la copia vencida del historial), si es nuestra.
    $anterior = url()->previous();
    $destino = $anterior === url('/') || str_starts_with($anterior, url('/').'/') ? $anterior : url('/');
@endphp

<x-errores.pagina titulo="La página venció" etiqueta="Error 419" arte="candado">
    Pasó mucho tiempo desde que la abriste. Volvé a cargarla e intentá de nuevo.

    <x-slot:acciones>
        <x-errores.accion :href="$destino">Volver a cargar</x-errores.accion>
    </x-slot:acciones>

    <x-slot:ayuda>
        ¿Te sigue pasando?
        <a href="mailto:{{ config('crokis.soporte.correo') }}">Escribinos</a>
    </x-slot:ayuda>
</x-errores.pagina>
