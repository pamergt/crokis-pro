{{--
    Skeleton de Finanzas mientras llegan las cifras (carga diferida de Livewire).
    No consulta nada: dibuja las tres tarjetas y las filas que va a ver la persona.
--}}
<x-finanzas.pagina>
    <x-finanzas.vistas actual="cobros" />

    <div class="flex flex-col gap-[18px]" aria-busy="true">
        <span class="sr-only" role="status">Cargando los cobros…</span>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-[14px]">
            @foreach (['w-[46%]', 'w-[38%]', 'w-[52%]'] as $ancho)
                <div class="flex flex-col gap-[11px] p-[18px] border border-borde rounded-2xl bg-superficie-clara">
                    <x-esqueleto class="h-3 {{ $ancho }}" />
                    <x-esqueleto class="h-[26px] w-[70%] rounded-lg!" />
                    <x-esqueleto class="h-[10px] w-[52%]" />
                </div>
            @endforeach
        </div>

        <div class="border border-borde rounded-2xl overflow-hidden">
            @foreach (['w-[124px]', 'w-24', 'w-[138px]', 'w-[108px]', 'w-[120px]', 'w-[92px]'] as $ancho)
                <div class="flex items-center gap-[14px] px-[18px] py-4 border-b border-borde-suave">
                    <x-esqueleto class="flex-1 h-4" />
                    <x-esqueleto class="h-4 {{ $ancho }}" />
                    <x-esqueleto class="w-[82px] h-6 rounded-full!" />
                </div>
            @endforeach
        </div>
    </div>
</x-finanzas.pagina>
