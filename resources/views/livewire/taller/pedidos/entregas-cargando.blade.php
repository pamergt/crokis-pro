{{--
    Skeleton de Entregas mientras llega el tablero (carga diferida de Livewire).
    No consulta nada: dibuja las mismas cifras y columnas que va a ver la persona.
--}}
<div class="flex flex-col gap-4 leading-[normal]" aria-busy="true">
    <span class="sr-only" role="status">Cargando las entregas…</span>

    <div class="grid grid-cols-2 lg:grid-cols-[repeat(4,minmax(150px,1fr))] gap-[10px]">
        @for ($cifra = 0; $cifra < 4; $cifra++)
            <div class="flex flex-col gap-[7px] px-[15px] py-[13px] border border-borde rounded-[13px] bg-white">
                <x-esqueleto class="h-[25px] w-8" />
                <x-esqueleto class="h-[14px] w-[70%]" />
            </div>
        @endfor
    </div>

    <div class="flex gap-[11px] overflow-x-auto pb-[6px] items-start">
        @foreach (\App\Enums\FaseDeEnvio::cases() as $posicion => $fase)
            <div class="flex-none w-[257px] lg:w-[269px] min-h-[225px] box-border flex flex-col gap-[10px] p-[11px] rounded-[14px] bg-superficie-clara border-[1.5px] border-borde">
                <div class="flex items-center gap-2">
                    <span class="size-2 flex-none rounded-full" style="background:{{ $fase->colores()['punto'] }}"></span>
                    <x-esqueleto class="h-[13px] w-24" />
                </div>
                @if ($posicion < 5)
                    <x-esqueleto class="h-[104px] w-full rounded-[11px]" />
                @endif
                @if ($posicion % 2 === 1)
                    <x-esqueleto class="h-[104px] w-full rounded-[11px]" />
                @endif
            </div>
        @endforeach
    </div>
</div>
