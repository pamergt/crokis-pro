{{--
    Skeleton de Planes mientras llega el contenido (carga diferida de Livewire y
    búsquedas). No consulta nada: cuatro tarjetas y cuatro filas de ejemplo.
--}}
<div class="flex-1 w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]" aria-busy="true">
    <span class="sr-only" role="status">Cargando planes…</span>
    @include('livewire.admin.planes.esqueleto')
</div>
