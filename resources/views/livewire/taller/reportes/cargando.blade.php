{{--
    Skeleton de Reportes mientras llega el reporte (carga diferida de
    Livewire). No consulta nada: las mismas tarjetas que va a ver la persona.
--}}
<div class="flex flex-col gap-[18px]" aria-busy="true">
    <span class="sr-only" role="status">Cargando tus reportes…</span>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(210px,1fr))] gap-[14px]">
        @foreach (array_slice(['w-[44%]', 'w-[58%]', 'w-[38%]', 'w-[50%]'], 0, $conMontos ? 4 : 2) as $ancho)
            <div class="flex flex-col gap-[11px] p-[18px] border border-borde rounded-2xl bg-superficie-clara">
                <x-esqueleto class="h-3 {{ $ancho }}" />
                <x-esqueleto class="h-[26px] w-[72%] rounded-lg" />
                <x-esqueleto class="h-[10px] w-[48%]" />
            </div>
        @endforeach
    </div>

    @if ($conMontos)
        <div class="flex flex-col gap-3 p-[18px] border border-borde rounded-2xl bg-superficie-clara">
            <x-esqueleto class="h-[14px] w-[180px]" />
            <x-esqueleto class="h-[190px] rounded-xl" />
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[repeat(2,minmax(0,1fr))] gap-[14px]">
        <x-esqueleto class="h-[230px] rounded-2xl" />
        <x-esqueleto class="h-[230px] rounded-2xl" />
    </div>
</div>
