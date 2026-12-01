{{--
    Controles de teclado para mover un trabajo sin arrastrar: elegir un día o
    una máquina. Quedan ocultos hasta que reciben el foco (arrastrar no es
    accesible). Llaman a la acción `mover(trabajo, columna)`; el servidor decide.

    `opciones`: ['dias' => [columna => texto], 'maquinas' => [columna => texto]].
--}}
@props(['uuid', 'numero', 'opciones'])

<div class="sr-only focus-within:not-sr-only focus-within:flex focus-within:flex-col focus-within:gap-[6px]">
    @foreach (['dias' => 'Día…', 'maquinas' => 'Máquina…'] as $clave => $titulo)
        <select aria-label="{{ $clave === 'dias' ? 'Cambiar el día' : 'Cambiar la máquina' }} de {{ $numero }}"
                x-on:change="if ($event.target.value) { $wire.mover(@js($uuid), $event.target.value); $event.target.value = '' }"
                class="w-full h-9 box-border px-2 text-[12.5px] text-tinta bg-white border-[1.5px] border-borde rounded-lg focus:border-primario">
            <option value="">{{ $titulo }}</option>
            @foreach ($opciones[$clave] as $columna => $texto)
                <option value="{{ $columna }}">{{ $texto }}</option>
            @endforeach
        </select>
    @endforeach
</div>
