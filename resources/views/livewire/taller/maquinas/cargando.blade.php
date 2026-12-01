{{--
    Skeleton de Máquinas y capacidad mientras llega el contenido (carga
    diferida de Livewire). No consulta nada: cuatro tarjetas de ejemplo.
--}}
<div class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(330px,1fr))] gap-[14px]" aria-busy="true">
    <span class="sr-only" role="status">Cargando tus máquinas…</span>
    @foreach (['h-24', 'h-[120px]', 'h-[104px]', 'h-[88px]'] as $alto)
        <div class="flex flex-col gap-3 p-[18px] border border-borde rounded-2xl bg-superficie-clara">
            <x-esqueleto class="h-4 w-[64%]" />
            <x-esqueleto class="h-3 w-[40%]" />
            <x-esqueleto class="{{ $alto }} rounded-[11px]" />
        </div>
    @endforeach
</div>
