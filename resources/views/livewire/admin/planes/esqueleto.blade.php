{{-- Las barras que pulsan del skeleton de Planes (tarjetas y tabla). --}}
@php($anchos = ['w-[48%]', 'w-[62%]', 'w-[40%]', 'w-[54%]'])

<div aria-hidden="true" class="flex flex-col gap-3">
    <div class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(268px,1fr))] gap-3">
        @foreach ($anchos as $ancho)
            <div class="flex flex-col gap-[10px] p-4 border border-borde rounded-[13px] bg-white">
                <x-esqueleto class="h-[13px] {{ $ancho }} rounded-[5px] [animation-duration:1.3s]" />
                <x-esqueleto class="h-[26px] w-[58%] rounded-[7px] [animation-duration:1.3s]" />
                <x-esqueleto class="h-[76px] rounded-[10px] [animation-duration:1.3s]" />
            </div>
        @endforeach
    </div>
    <div class="border border-borde rounded-[14px] overflow-hidden bg-white">
        @foreach ($anchos as $ancho)
            <div class="flex items-center gap-3 px-[14px] py-[13px] border-b border-borde-suave">
                <x-esqueleto class="flex-1 h-[13px] rounded-[5px] [animation-duration:1.3s]" />
                <x-esqueleto class="h-[13px] {{ $ancho }} rounded-[5px] [animation-duration:1.3s]" />
                <x-esqueleto class="w-[74px] h-[21px] rounded-full [animation-duration:1.3s]" />
            </div>
        @endforeach
    </div>
</div>
