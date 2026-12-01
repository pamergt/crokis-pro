{{--
    Bandeja «Sin asignar»: los trabajos a los que les falta día o máquina y los
    pedidos aprobados que todavía no tienen horas programadas. Se arrastran a un
    día o a una máquina (o se acomodan con «Asignar a…»); lo que se suelta acá
    sale de la agenda. Los pedidos sin horas piden cuántas antes de asignarse.

    La zona que recibe lo soltado es la fila de tarjetas (`data-columna="bandeja"`).
--}}
@props(['pendientes', 'sinAsignar', 'opciones'])

<div class="flex flex-col gap-3 px-4 py-[15px] border-[1.5px] border-dashed rounded-2xl {{ $sinAsignar > 0 ? 'bg-[#FFFAF8] border-coral-borde' : 'bg-superficie-clara border-[#DCE7E7]' }}">
    <div class="flex flex-wrap items-center justify-between gap-[10px]">
        <div class="flex flex-col gap-[3px] min-w-0">
            <span class="text-[14.5px] font-semibold text-tinta">Sin asignar · {{ $sinAsignar === 1 ? '1 pedido' : $sinAsignar.' pedidos' }}</span>
            <span class="text-[12.5px] leading-[1.45] text-gris">Arrastralos a un día o a una máquina, o dejá que el sistema los acomode donde hay hueco.</span>
        </div>
        @if ($pendientes !== [])
            <button type="button" wire:click="asignarTodos" wire:loading.attr="disabled"
                    class="min-h-10 flex-none px-[15px] bg-white text-primario border-[1.5px] border-primario rounded-[9px] text-[13.5px] font-semibold hover:bg-primario-suave">Asignar automáticamente</button>
        @endif
    </div>

    <div data-columna="bandeja" aria-label="Sin asignar" class="flex gap-[10px] overflow-x-auto pb-0.5 min-h-[40px]">
        @forelse ($pendientes as $pendiente)
            <div wire:key="pendiente-{{ $pendiente->trabajo ?? $pendiente->pedido }}" @if (! $pendiente->esNuevo()) data-tarjeta="{{ $pendiente->trabajo }}" @endif
                 class="flex-none w-[264px] flex flex-col gap-2 p-3 bg-white border border-l-[3px] border-borde border-l-primario rounded-xl shadow-[0_1px_3px_rgba(18,51,58,.06)] hover:border-primario {{ $pendiente->esNuevo() ? '' : 'cursor-grab' }}">
                <div class="flex items-center justify-between gap-2">
                    <a href="{{ route('taller.pedidos.detalle', $pendiente->pedido) }}" draggable="false" class="text-[11.5px] font-semibold text-primario tabular-nums no-underline">{{ $pendiente->numero }}</a>
                    @if ($pendiente->esNuevo())
                        <label class="flex items-center gap-1 text-[11.5px] font-semibold text-tinta-suave tabular-nums">
                            <span class="sr-only">Horas para {{ $pendiente->numero }}</span>
                            <input type="number" min="1" max="24" step="1" inputmode="numeric" wire:model="horas.{{ $pendiente->pedido }}" placeholder="—"
                                   class="w-[52px] h-6 -my-[4px] box-border px-[6px] text-[12px] font-semibold text-tinta text-right bg-white border-[1.5px] border-borde rounded-[7px] outline-none focus:border-primario">
                            h
                        </label>
                    @else
                        <span class="text-[11.5px] font-semibold text-tinta-suave tabular-nums">{{ $pendiente->horas }} h</span>
                    @endif
                </div>
                <div class="flex flex-col gap-0.5">
                    <span class="text-[13.5px] font-semibold text-tinta leading-[1.3]">{{ $pendiente->cliente }}</span>
                    <span class="text-[12.5px] text-gris leading-[1.35]">{{ $pendiente->producto }}</span>
                </div>
                <div class="flex items-center justify-between gap-2 pt-2 border-t border-borde-suave">
                    <span class="text-[11.5px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $pendiente->tecnica }}</span>
                    <span class="flex-none text-[11.5px] font-semibold text-tinta-suave">Sin programar</span>
                </div>
                @if ($pendiente->sugerencia !== null)
                    <button type="button" wire:loading.attr="disabled"
                            wire:click="{{ $pendiente->esNuevo() ? "programarPedido('{$pendiente->pedido}')" : "asignar('{$pendiente->trabajo}')" }}"
                            class="min-h-9 bg-superficie text-primario rounded-lg text-[12.5px] font-semibold hover:bg-primario-suave">Asignar a {{ $pendiente->sugerencia }}</button>
                @else
                    <span class="flex items-center justify-center min-h-9 bg-superficie text-gris rounded-lg text-[12.5px] font-semibold">No hay máquinas disponibles</span>
                @endif
                @if (! $pendiente->esNuevo())
                    <x-produccion.mover :uuid="$pendiente->trabajo" :numero="$pendiente->numero" :$opciones />
                @endif
            </div>
        @empty
            <span class="py-[10px] text-[13px] text-gris">Todo lo de esta semana ya tiene día y máquina. Soltá acá cualquier trabajo que quieras sacar de la agenda.</span>
        @endforelse
    </div>
</div>
