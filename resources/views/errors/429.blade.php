{{-- 429: demasiadas solicitudes seguidas (límites de `throttle`). --}}
<x-errores.pagina titulo="Demasiados intentos" etiqueta="Error 429" arte="pausa">
    Hiciste muchas solicitudes seguidas. Esperá un momento y volvé a intentar.

    <x-slot:acciones>
        <x-errores.accion :href="url('/')" x-data x-on:click="$volverAtras($event)">Volver</x-errores.accion>
    </x-slot:acciones>

    <x-slot:ayuda>
        ¿Necesitás ayuda para entrar?
        <a href="mailto:{{ config('crokis.soporte.correo') }}">Escribinos</a>
    </x-slot:ayuda>
</x-errores.pagina>
