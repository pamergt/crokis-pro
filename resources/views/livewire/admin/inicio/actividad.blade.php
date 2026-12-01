{{--
    «Actividad reciente»: el filtro es solo de interfaz (Alpine); cada filtro
    trae ya sus novedades. `$filtros` sale de ActividadDelPanel::filtros().
--}}
<section aria-labelledby="titulo-actividad" x-data="{ filtro: 'todo' }" class="min-w-0 flex flex-col gap-3 p-4 border border-borde rounded-[14px] bg-white">
    <div class="flex flex-wrap items-center justify-between gap-[10px]">
        <h3 id="titulo-actividad" class="m-0 text-[14.5px] font-semibold">Actividad reciente</h3>
        <div role="group" aria-label="Filtrar la actividad" class="flex p-0.5 bg-superficie border border-borde rounded-lg gap-0.5">
            @foreach ($filtros as $clave => $filtro)
                <button type="button" x-on:click="filtro = '{{ $clave }}'" x-bind:aria-pressed="filtro === '{{ $clave }}'"
                        x-bind:class="{ 'bg-white text-primario': filtro === '{{ $clave }}', 'bg-transparent text-gris': filtro !== '{{ $clave }}' }"
                        class="min-h-[30px] px-[9px] border-0 rounded-md text-[11.5px] font-semibold">{{ $filtro['etiqueta'] }}</button>
            @endforeach
        </div>
    </div>

    @foreach ($filtros as $clave => $filtro)
        <div x-show="filtro === '{{ $clave }}'" @unless ($loop->first) x-cloak @endunless class="flex flex-col">
            @forelse ($filtro['novedades'] as $novedad)
                <x-admin-inicio.novedad :$novedad />
            @empty
                <span class="py-[22px] text-center text-[12.5px] text-gris">Nada de este tipo en los últimos días.</span>
            @endforelse
        </div>
    @endforeach

    @if ($urlRegistro)
        <a href="{{ $urlRegistro }}" class="text-[12.5px] font-medium no-underline">Ver todo el registro</a>
    @endif
</section>
