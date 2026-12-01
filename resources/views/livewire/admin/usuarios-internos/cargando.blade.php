{{-- Skeleton de la lista mientras llegan los resultados. --}}
<div aria-hidden="true" class="border border-borde rounded-[14px] overflow-hidden bg-white">
    @foreach (['w-[120px]', 'w-24', 'w-[132px]', 'w-[104px]', 'w-28'] as $ancho)
        <div class="flex items-center gap-3 px-4 py-[14px] border-b border-borde-suave *:block *:bg-borde-tenue *:animate-pulso *:[animation-duration:1.3s]">
            <span class="size-[34px] flex-none rounded-[9px]"></span>
            <span class="flex-1 h-[14px] rounded-[5px]"></span>
            <span class="{{ $ancho }} h-[14px] rounded-[5px]"></span>
            <span class="w-[78px] h-[22px] rounded-[99px]"></span>
        </div>
    @endforeach
</div>
