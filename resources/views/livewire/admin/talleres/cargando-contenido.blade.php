{{-- Skeleton del contenido (lista o tarjetas de capacidad), mientras llega una búsqueda nueva. --}}
@if ($vista === 'capacidad')
    <div aria-hidden="true" class="grid gap-3 grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(330px,1fr))]">
        @foreach (range(1, 3) as $n)
            <div class="flex flex-col gap-3 p-[15px] border border-borde rounded-[13px] bg-white *:block *:bg-borde-tenue *:animate-pulso *:[animation-duration:1.3s]">
                <span class="h-[34px] w-3/4 rounded-[9px]"></span>
                <span class="h-[22px] w-1/3 rounded-[5px]"></span>
                <span class="h-[9px] rounded-full"></span>
                <span class="h-[56px] rounded-[9px]"></span>
            </div>
        @endforeach
    </div>
@else
    <div aria-hidden="true" class="border border-borde rounded-[14px] overflow-hidden bg-white">
        @foreach (['w-[110px]', 'w-[82px]', 'w-[124px]', 'w-24', 'w-[116px]', 'w-[88px]', 'w-[104px]'] as $ancho)
            <div class="flex items-center gap-3 px-4 py-[14px] border-b border-borde-suave *:block *:bg-borde-tenue *:animate-pulso *:[animation-duration:1.3s]">
                <span class="size-8 flex-none rounded-[9px]"></span>
                <span class="flex-1 h-[14px] rounded-[5px]"></span>
                <span class="{{ $ancho }} h-[14px] rounded-[5px]"></span>
                <span class="w-[76px] h-[22px] rounded-[99px]"></span>
            </div>
        @endforeach
    </div>
@endif
