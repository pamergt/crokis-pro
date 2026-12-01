{{-- Pedidos → Lista: tabla en escritorio, tarjetas en móvil. Cada fila abre el detalle. --}}
@if ($filas === [])
    <div class="flex flex-col items-center gap-3 px-6 py-[44px] border border-borde rounded-2xl bg-superficie-clara text-center">
        <h2 class="m-0 text-[19px] font-semibold tracking-[-.01em]">No hay pedidos con estos filtros</h2>
        <p class="m-0 max-w-[430px] text-[14px] leading-[1.6] text-gris text-pretty">Probá con otro estado, otra fecha o con otra palabra en la búsqueda.</p>
        <button type="button" wire:click="limpiarFiltros"
                class="min-h-[44px] px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold hover:border-primario hover:bg-superficie">Quitar filtros</button>
    </div>
@else
    {{-- Escritorio --}}
    <div class="hidden lg:block border border-borde rounded-2xl overflow-auto">
        <div class="min-w-[916px] grid grid-cols-[86px_minmax(150px,1.1fr)_minmax(180px,1.4fr)_62px_118px_130px] gap-3 px-[18px] py-3 bg-superficie border-b border-borde">
            <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">N° pedido</span>
            <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Cliente</span>
            <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Producto y técnica</span>
            <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-right">Cant.</span>
            <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-left">Entrega</span>
            <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris text-center">Estado</span>
        </div>
        @foreach ($filas as $fila)
            <a wire:key="fila-{{ $fila->uuid }}" href="{{ route('taller.pedidos.detalle', $fila->uuid) }}"
               class="min-w-[916px] grid grid-cols-[86px_minmax(150px,1.1fr)_minmax(180px,1.4fr)_62px_118px_130px] gap-3 items-center px-[18px] py-[14px] border-b border-borde-suave no-underline text-tinta hover:text-tinta hover:bg-superficie-clara">
                <span class="text-[13px] font-semibold text-primario tabular-nums">{{ $fila->numero }}</span>
                <span class="min-w-0 text-[13.5px] font-medium text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->cliente }}</span>
                <span class="min-w-0 flex flex-col gap-0.5">
                    <span class="text-[13px] text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila->producto }}</span>
                    <span class="text-[12px] text-gris">{{ $fila->tecnica }}</span>
                </span>
                <span class="text-[13px] text-tinta tabular-nums text-right">{{ number_format($fila->cantidad) }}</span>
                <span class="text-[13px] font-medium {{ $fila->vencido ? 'text-error' : 'text-tinta' }}">{{ $fila->fecha }}</span>
                <x-pildora :bg="$fila->estado->colores()['bg']" :fg="$fila->estado->colores()['fg']" class="justify-center text-[11.5px]! whitespace-normal!">{{ $fila->estado->etiqueta() }}</x-pildora>
            </a>
        @endforeach
    </div>

    {{-- Móvil --}}
    <div class="lg:hidden flex flex-col gap-[10px]">
        @foreach ($filas as $fila)
            <a wire:key="tarjeta-{{ $fila->uuid }}" href="{{ route('taller.pedidos.detalle', $fila->uuid) }}"
               class="flex flex-col gap-[10px] p-[14px] border border-borde rounded-[14px] no-underline text-tinta hover:text-tinta">
                <span class="text-[12.5px] font-semibold text-primario tabular-nums">{{ $fila->numero }}</span>
                <div class="flex flex-col gap-[3px]">
                    <span class="text-[14.5px] font-semibold text-tinta">{{ $fila->cliente }}</span>
                    <span class="text-[13px] text-gris">{{ $fila->producto }} · {{ number_format($fila->cantidad) }}</span>
                </div>
                <div class="flex items-center justify-between gap-[10px]">
                    <span class="text-[12.5px] font-medium {{ $fila->vencido ? 'text-error' : 'text-tinta' }}">{{ $fila->fecha }}</span>
                    <x-pildora :bg="$fila->estado->colores()['bg']" :fg="$fila->estado->colores()['fg']" class="text-[11.5px]! whitespace-normal!">{{ $fila->estado->etiquetaCorta() }}</x-pildora>
                </div>
            </a>
        @endforeach
    </div>

    @if ($hayMas)
        <button type="button" wire:click="mostrarMas" wire:loading.attr="disabled" wire:target="mostrarMas"
                class="self-center min-h-[44px] px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold hover:border-primario hover:bg-superficie">Mostrar más pedidos</button>
    @endif
@endif
