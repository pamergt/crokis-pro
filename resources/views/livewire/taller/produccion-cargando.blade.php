{{--
    Skeleton de Producción mientras llegan los datos (carga diferida de Livewire).
    No consulta nada: dibuja la barra apagada y cinco columnas que pulsan.
--}}
@php
    $columnas = [[86, 110], [120, 70], [70, 96], [104, 80], [90, 112]];
@endphp

<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]" aria-busy="true">
    <div class="w-full {{ $vista === 'carga' ? 'max-w-[1180px]' : 'max-w-full' }} mx-auto flex flex-col gap-[18px]">
        <span class="sr-only" role="status">Cargando la agenda…</span>

        <x-produccion.barra :$vista :$pestanas :semana="$etiquetaDeSemana" :$claveDeSemana cargando />

        <div class="flex gap-3 overflow-hidden">
            @foreach ($columnas as [$primero, $segundo])
                <div class="flex-1 min-w-0 flex flex-col gap-[10px] p-3 border border-borde rounded-[14px] bg-superficie-clara">
                    <x-esqueleto class="h-[14px] w-[70%] rounded-md" />
                    <x-esqueleto class="h-2 rounded-full" />
                    <x-esqueleto class="rounded-xl" style="height:{{ $primero }}px" />
                    <x-esqueleto class="rounded-xl" style="height:{{ $segundo }}px" />
                </div>
            @endforeach
        </div>
    </div>
</div>
