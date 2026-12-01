{{-- Tarjeta «Próximos a entregar»: el slot son sus filas. --}}
@props(['href' => null])

<div class="min-w-0 flex flex-col border border-borde rounded-2xl overflow-hidden">
    <div class="flex items-center justify-between gap-3 px-[18px] py-4 border-b border-borde">
        <div class="flex flex-col gap-0.5">
            <span class="text-[15.5px] font-semibold">Próximos a entregar</span>
            <span class="text-[12.5px] text-gris">Los siguientes 7 días</span>
        </div>
        @if ($href)
            <a href="{{ $href }}" class="text-[13px] font-medium no-underline whitespace-nowrap">Ver todos</a>
        @endif
    </div>
    <div class="flex flex-col">
        {{ $slot }}
    </div>
</div>
