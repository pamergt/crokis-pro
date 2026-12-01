{{-- Skeleton de la lista de clientes mientras llegan los datos: siete filas con avatar y dos barras. --}}
<div aria-hidden="true" class="border border-borde rounded-2xl overflow-hidden">
    @foreach (['w-[120px]', 'w-[92px]', 'w-[136px]', 'w-[104px]', 'w-[118px]', 'w-[96px]', 'w-[128px]'] as $ancho)
        <div class="flex items-center gap-[14px] px-[18px] py-4 border-b border-borde-suave *:block *:bg-borde-tenue *:animate-pulso *:[animation-duration:1.3s]">
            <span class="size-[38px] flex-none rounded-[11px]"></span>
            <span class="flex-1 h-4 rounded-md"></span>
            <span class="{{ $ancho }} h-4 rounded-md"></span>
        </div>
    @endforeach
</div>
