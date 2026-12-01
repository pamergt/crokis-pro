{{--
    Skeleton del dashboard del panel mientras llegan los números (carga
    diferida de Livewire). No consulta nada: dibuja la misma estructura que
    va a ver la persona.
--}}
<div class="px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]" aria-busy="true">
    <div class="w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">
        <span class="sr-only" role="status">Cargando el panel…</span>

        <x-admin-inicio.encabezado :$urlCrear cargando />

        <div aria-hidden="true" class="flex flex-col gap-[14px]">
            <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(196px,1fr))] gap-3">
                @foreach (['w-[52%]', 'w-[62%]', 'w-[46%]', 'w-[56%]', 'w-1/2'] as $ancho)
                    <div class="flex flex-col gap-[9px] p-[15px] border border-borde rounded-[13px] bg-white *:block *:bg-borde-tenue *:animate-pulso *:[animation-duration:1.3s]">
                        <span class="h-[11px] {{ $ancho }} rounded-[5px]"></span>
                        <span class="h-6 w-[62%] rounded-[7px]"></span>
                        <span class="h-[9px] w-4/5 rounded-[5px]"></span>
                    </div>
                @endforeach
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] gap-3 *:block *:h-[250px] *:rounded-[14px] *:bg-borde-tenue *:animate-pulso *:[animation-duration:1.3s]">
                <span></span>
                <span></span>
            </div>
        </div>
    </div>
</div>
