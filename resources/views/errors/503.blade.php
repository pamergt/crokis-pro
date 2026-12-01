{{-- 503: modo mantenimiento. No consulta sesión ni base. --}}
<x-errores.pagina titulo="Estamos en mantenimiento" etiqueta="Error 503" arte="pausa">
    Estamos haciendo mejoras en Crokis Pro. Volvé a intentar en unos minutos.

    <x-slot:acciones>
        <x-errores.accion :href="url()->current()">Volver a intentar</x-errores.accion>
    </x-slot:acciones>

    <x-slot:ayuda>
        ¿Es urgente?
        <a href="mailto:{{ config('crokis.soporte.correo') }}">Escribinos</a>
    </x-slot:ayuda>
</x-errores.pagina>
