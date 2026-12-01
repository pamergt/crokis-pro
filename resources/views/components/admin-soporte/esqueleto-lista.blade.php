{{-- Skeleton de la lista de tickets: siete filas con las formas de la tabla. --}}
<div aria-hidden="true" class="border border-borde rounded-[14px] overflow-hidden bg-white">
    @foreach (['w-[110px]', 'w-[86px]', 'w-[124px]', 'w-[98px]', 'w-[116px]', 'w-[90px]', 'w-[104px]'] as $ancho)
        <div class="flex items-center gap-3 px-4 py-[14px] border-b border-borde-suave *:block *:bg-borde-tenue *:animate-pulso *:[animation-duration:1.3s]">
            <span class="w-[52px] h-[14px] flex-none rounded-[5px]"></span>
            <span class="flex-1 h-[14px] rounded-[5px]"></span>
            <span class="{{ $ancho }} h-[14px] rounded-[5px]"></span>
            <span class="w-[74px] h-[22px] rounded-full"></span>
        </div>
    @endforeach
</div>
