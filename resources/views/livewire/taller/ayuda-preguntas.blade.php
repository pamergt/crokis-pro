{{--
    Preguntas frecuentes: búsqueda, temas con conteo y la lista agrupada por tema.
    `abierta` (Alpine, entrelazada con el componente) es la clave de la pregunta abierta.
--}}
<div class="flex flex-col gap-[18px]" x-data="{ abierta: $wire.$entangle('abierta') }">
    <div class="flex flex-col gap-3">
        <x-ayuda.buscador wire:model.live.debounce.300ms="consulta" />

        <div class="flex flex-wrap gap-2">
            <x-ayuda.tema :activo="$tema === 'todos'" :cuenta="$total" wire:click="elegirTema('todos')">Todas</x-ayuda.tema>
            @foreach ($temas as $item)
                <x-ayuda.tema wire:key="tema-{{ $item->clave }}" :activo="$tema === $item->clave" :cuenta="$item->preguntas_count"
                              wire:click="elegirTema('{{ $item->clave }}')">{{ $item->nombre }}</x-ayuda.tema>
            @endforeach
        </div>
    </div>

    @if ($grupos->isEmpty())
        <x-ayuda.sin-resultados :consulta="trim($consulta)" />
    @else
        <div class="flex flex-col gap-5">
            @foreach ($grupos as $grupo)
                <section wire:key="grupo-{{ $grupo->clave }}" class="flex flex-col gap-[9px]" aria-label="{{ $grupo->nombre }}">
                    <div class="flex items-center gap-[10px] px-0.5">
                        <x-icono :nombre="$grupo->icono()" tamano="17" trazo="1.9" class="text-primario" />
                        <h2 class="m-0 text-[12px] font-semibold tracking-[.08em] uppercase text-tinta-suave">{{ $grupo->nombre }}</h2>
                        <span class="flex-1 h-px bg-borde-suave"></span>
                    </div>
                    @foreach ($grupo->preguntas as $pregunta)
                        <x-ayuda.pregunta wire:key="pregunta-{{ $pregunta->clave }}" :$pregunta
                                          :enlace="$enlaces[$pregunta->enlace_modulo] ?? null"
                                          :voto="$votos[$pregunta->id] ?? null" />
                    @endforeach
                </section>
            @endforeach
        </div>
    @endif
</div>
