{{-- 404: la página no existe (o la persona no debe saber que existe). --}}
@php($inicio = auth()->user()?->esInterno() ? route('admin.inicio') : url('/'))

<x-errores.pagina titulo="No encontramos esta página" etiqueta="Error 404" arte="no-encontrado">
    El enlace puede estar roto o la página ya no existe.

    <x-slot:acciones>
        <x-errores.accion :href="$inicio">Ir al inicio</x-errores.accion>
    </x-slot:acciones>

    <x-slot:ayuda>
        ¿Llegaste desde un enlace compartido?
        <a href="mailto:{{ config('crokis.soporte.correo') }}">Escribinos</a>
    </x-slot:ayuda>
</x-errores.pagina>
