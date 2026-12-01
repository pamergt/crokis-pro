{{--
    Skeleton de Clientes mientras llega la lista (carga diferida de Livewire).
    No consulta los clientes: dibuja las filas que va a ver la persona.
--}}
<x-clientes.pagina aria-busy="true">
    <span class="sr-only" role="status">Cargando tus clientes…</span>

    <x-clientes.esqueleto-lista />
</x-clientes.pagina>
