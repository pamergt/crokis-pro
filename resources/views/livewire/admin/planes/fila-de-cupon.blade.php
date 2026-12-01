{{-- Fila de la tabla de cupones. `$fila` viene de ListaDeCupones::fila(). --}}
<div role="listitem" class="min-w-[580px] grid grid-cols-[minmax(140px,1.4fr)_104px_minmax(104px,.9fr)_112px_88px] gap-[10px] items-center px-3 py-[11px] border-b border-borde-suave {{ $fila['activo'] ? 'bg-white' : 'bg-[#FBFDFD]' }} {{ $fila['activo'] ? '' : ($fila['cerrado'] ? 'opacity-[.72]' : 'opacity-[.85]') }}">
    <span class="min-w-0 flex flex-col gap-px">
        <span class="text-[13px] font-bold tracking-[.04em] text-tinta tabular-nums">{{ $fila['codigo'] }}</span>
        <span class="text-[11px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila['aplica'] }}</span>
        <span class="text-[10.5px] text-gris-suave tabular-nums overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila['vigencia'] }}</span>
    </span>

    <span class="text-[13px] font-semibold text-primario tabular-nums">{{ $fila['descuento'] }}</span>

    <span class="min-w-0 flex flex-col gap-1">
        <span class="text-[12px] text-tinta tabular-nums">{{ $fila['usos'] }}</span>
        <span class="block h-[5px] rounded-full bg-borde-tenue overflow-hidden" aria-hidden="true">
            <span class="block h-full rounded-full {{ $fila['agotado'] ? 'bg-ambar' : 'bg-primario' }}" style="width: {{ $fila['porcentajeDeUso'] }}%"></span>
        </span>
    </span>

    <span class="flex justify-center">
        <x-admin-planes.pildora :colores="$fila['colores']">{{ $fila['estado']->etiqueta() }}</x-admin-planes.pildora>
    </span>

    <span class="flex justify-end gap-[6px]">
        @if ($puedeGestionar)
            @php([$etiqueta, $llamada, $peligro] = $fila['accion'])
            <button type="button" wire:click="{{ $llamada }}"
                    class="min-h-8 px-[10px] bg-white border-[1.5px] border-borde rounded-lg text-[11.5px] font-semibold whitespace-nowrap hover:border-primario {{ $peligro ? 'text-coral-fuerte' : 'text-primario' }}">{{ $etiqueta }}</button>
        @endif
    </span>
</div>
