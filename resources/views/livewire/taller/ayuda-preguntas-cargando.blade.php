{{--
    Skeleton de las preguntas frecuentes mientras llegan (carga diferida de
    Livewire): la búsqueda y los temas con su conteo, y seis filas de ejemplo.
--}}
<div class="flex flex-col gap-[18px]" aria-busy="true">
    <div class="flex flex-col gap-3">
        <x-ayuda.buscador />

        <div class="flex flex-wrap gap-2">
            <x-ayuda.tema :activo="true" :cuenta="$total">Todas</x-ayuda.tema>
            @foreach ($temas as $item)
                <x-ayuda.tema :cuenta="$item->preguntas_count">{{ $item->nombre }}</x-ayuda.tema>
            @endforeach
        </div>
    </div>

    <span class="sr-only" role="status">Cargando las preguntas frecuentes…</span>
    <div class="flex flex-col gap-2">
        @foreach (range(1, 6) as $fila)
            <div class="flex items-center gap-[14px] p-[18px] border border-borde rounded-[13px]">
                <x-esqueleto class="flex-1 h-[15px]" />
                <x-esqueleto class="size-[18px] flex-none rounded-[5px]" />
            </div>
        @endforeach
    </div>
</div>
