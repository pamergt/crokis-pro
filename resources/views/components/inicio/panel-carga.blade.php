{{-- Tarjeta «Carga de la semana»: el slot son sus barras y la nota del pie. --}}
<div class="min-w-0 flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
    <div class="flex flex-col gap-0.5">
        <span class="text-[15.5px] font-semibold">Carga de la semana</span>
        <span class="text-[12.5px] text-gris">Capacidad usada por técnica</span>
    </div>
    {{ $slot }}
</div>
