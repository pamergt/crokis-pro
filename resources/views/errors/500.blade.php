{{-- 500: falla nuestra. No consulta sesión ni base: tiene que poder dibujarse siempre. --}}
<x-errores.pagina titulo="Algo salió mal" etiqueta="Error 500" arte="no-encontrado">
    Tuvimos un problema de nuestro lado. Probá de nuevo en un momento.

    <x-slot:acciones>
        <x-errores.accion :href="url('/')">Ir al inicio</x-errores.accion>
    </x-slot:acciones>

    <x-slot:ayuda>
        ¿Te sigue pasando?
        <a href="mailto:{{ config('crokis.soporte.correo') }}">Escribinos</a>
    </x-slot:ayuda>
</x-errores.pagina>
