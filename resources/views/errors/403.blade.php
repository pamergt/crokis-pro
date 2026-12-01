{{-- 403: la persona está identificada pero su rol no alcanza. --}}
@php
    $usuario = auth()->user();
    $inicio = $usuario?->esInterno() ? route('admin.inicio') : url('/');
    $quien = $usuario === null ? null : implode(' · ', array_filter([$usuario->nombre, $usuario->rolActual()?->nombreCorto()]));
    $pedido = 'mailto:?subject='.rawurlencode('Necesito acceso en Crokis Pro').'&body='.rawurlencode('Hola, necesito acceso a esta sección de Crokis Pro: '.request()->url());
@endphp

<x-errores.pagina titulo="No tenés permiso para ver esto" etiqueta="Error 403" arte="candado" :meta="$quien">
    Esta sección está restringida para tu rol.

    <x-slot:acciones>
        <x-errores.accion :href="$inicio" x-data x-on:click="$volverAtras($event)">Volver</x-errores.accion>
    </x-slot:acciones>

    <x-slot:ayuda>
        ¿Necesitás acceso?
        <a href="{{ $pedido }}">Pedile permiso a tu administrador</a>
    </x-slot:ayuda>
</x-errores.pagina>
