{{--
    Skeleton de la lista de inventario: siete filas con el ancho del diseño.
    No consulta nada; es lo que se ve mientras llegan los insumos.
--}}
<div class="border border-borde rounded-2xl overflow-hidden">
    @foreach (['w-[118px]', 'w-[94px]', 'w-[132px]', 'w-[106px]', 'w-[120px]', 'w-[88px]', 'w-[124px]'] as $ancho)
        <div class="flex items-center gap-[14px] px-[18px] py-4 border-b border-borde-suave">
            <x-esqueleto class="flex-1 h-4" />
            <x-esqueleto class="{{ $ancho }} h-4" />
            <x-esqueleto class="w-[72px] h-6 rounded-full!" />
        </div>
    @endforeach
</div>
