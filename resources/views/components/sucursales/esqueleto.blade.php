{{--
    Skeleton de Sucursales: las mismas tarjetas que va a ver la persona (los seis totales, las ventas por
    sucursal y una tarjeta por sucursal). Con `selector` dibuja también la barra de periodos.
    No consulta nada.
--}}
@props(['selector' => false])

<div class="flex flex-col gap-[18px]" aria-busy="true">
    <span class="sr-only" role="status">Cargando tus sucursales…</span>

    @if ($selector)
        <x-esqueleto class="h-11 w-full max-w-[318px] rounded-[10px]" />
    @endif

    <div class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] lg:grid-cols-[repeat(auto-fit,minmax(178px,1fr))] gap-3">
        @foreach (['w-[44%]', 'w-[58%]', 'w-[38%]', 'w-[50%]', 'w-[46%]', 'w-[40%]'] as $ancho)
            <div class="flex flex-col gap-3 p-4 border border-borde rounded-[14px] bg-superficie-clara">
                <x-esqueleto class="h-3 {{ $ancho }}" />
                <x-esqueleto class="h-[28px] w-[70%] rounded-lg" />
                <x-esqueleto class="h-[10px] w-[48%]" />
            </div>
        @endforeach
    </div>

    <x-esqueleto class="h-[200px] rounded-2xl" />

    <div class="flex flex-col gap-3">
        @foreach (range(1, 3) as $sucursal)
            <x-esqueleto class="h-[176px] lg:h-[142px] rounded-2xl" />
        @endforeach
    </div>
</div>
