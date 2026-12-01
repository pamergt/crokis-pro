{{-- Chips de estado con su conteo y el orden de la lista. --}}
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar por estado">
    @foreach ([
        'todos' => ['Todos', null],
        'activo' => ['Activos', 'bg-exito'],
        'pendiente' => ['Invitación pendiente', 'bg-ambar'],
        'suspendido' => ['Suspendidos', 'bg-coral'],
    ] as $clave => [$etiqueta, $punto])
        @php($activo = $estadoActual === $clave)
        <button type="button" wire:click="$set('estado', '{{ $clave }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}"
                class="flex items-center gap-[7px] min-h-9 px-3 border-[1.5px] rounded-full text-[12.5px] hover:border-primario {{ $activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
            @if ($punto)
                <span class="size-[7px] rounded-full {{ $punto }}"></span>
            @endif
            {{ $etiqueta }}
            <span class="text-[11.5px] tabular-nums {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $conteos[$clave] }}</span>
        </button>
    @endforeach

    <select wire:model.live="orden" aria-label="Ordenar talleres"
            class="lg:ml-auto h-9 px-[10px] text-[12.5px] text-tinta bg-white border-[1.5px] border-borde rounded-lg outline-none focus:border-primario">
        @foreach ($ordenes as $clave => $etiqueta)
            <option value="{{ $clave }}">{{ $etiqueta }}</option>
        @endforeach
    </select>
</div>
