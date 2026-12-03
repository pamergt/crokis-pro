{{--
    Pedidos → Tablero: una columna por estado. Arrastrar una tarjeta propone un
    cambio de estado (tableroArrastrable); el servidor lo valida y, si no vale,
    la tarjeta se queda y se avisa por qué. Cada tarjeta trae un selector para
    teclado, oculto hasta que recibe el foco, porque arrastrar no es accesible.
--}}
@error('estado')
    <x-alerta tipo="error">{{ $message }}</x-alerta>
@enderror

<div x-data="tableroArrastrable('mover')" class="flex gap-3 overflow-x-auto pb-[6px] items-start">
    @foreach ($columnas as $columna)
        @php($colores = $columna['estado']->colores())
        <section wire:key="columna-{{ $columna['estado']->value }}" data-columna="{{ $columna['estado']->value }}" aria-label="{{ $columna['estado']->etiqueta() }}"
                 class="flex-none w-[277px] lg:w-[279px] flex flex-col gap-[10px] p-3 rounded-[14px] bg-superficie-clara border-[1.5px] border-borde min-h-[180px]">
            <div class="flex items-center justify-between gap-2 px-0.5">
                <span class="flex items-center gap-2">
                    <span class="size-2 rounded-full" style="background:{{ $colores['punto'] }}"></span>
                    <h2 class="m-0 text-[13px] font-semibold text-tinta">
                        <span class="lg:hidden">{{ $columna['estado']->etiquetaCorta() }}</span><span class="hidden lg:inline">{{ $columna['estado']->etiqueta() }}</span>
                    </h2>
                </span>
                <span class="text-[12px] font-semibold text-gris">{{ $columna['total'] }}</span>
            </div>

            {{-- Solo las tarjetas llevan data-tarjeta; el resto de la columna no se arrastra. --}}
            @foreach ($columna['tarjetas'] as $tarjeta)
                @php($fila = $tarjeta['fila'])
                <div wire:key="tarjeta-{{ $fila->uuid }}" data-tarjeta="{{ $fila->uuid }}"
                     class="bg-white border border-borde rounded-xl cursor-grab shadow-[0_1px_3px_rgba(18,51,58,.06)] hover:border-primario hover:shadow-[0_4px_14px_color-mix(in_srgb,var(--color-primario)_12%,transparent)]">
                    <a href="{{ route('taller.pedidos.detalle', $fila->uuid) }}" draggable="false"
                       class="flex flex-col gap-[9px] p-[13px] no-underline text-tinta hover:text-tinta">
                        <span class="text-[11.5px] font-semibold text-primario tabular-nums">{{ $fila->numero }}</span>
                        <span class="flex flex-col gap-[3px]">
                            <span class="text-[13.5px] font-semibold text-tinta leading-[1.35]">{{ $fila->cliente }}</span>
                            <span class="text-[12.5px] leading-[1.4] text-gris">{{ $fila->producto }}</span>
                        </span>
                        <span class="flex items-center gap-[7px] pt-2 border-t border-borde-suave {{ $fila->vencido ? 'text-error' : 'text-gris' }}">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="6" width="16" height="14" rx="2"></rect><path d="M4 10h16M9 4v3M15 4v3"></path></svg>
                            <span class="text-[12px] font-medium">{{ $fila->fecha }}</span>
                            @if ($columna['estado'] === \App\Enums\EstadoPedido::ListoParaEntregar)
                                <span class="ml-auto px-2 py-0.5 rounded-full text-[10px] font-semibold whitespace-nowrap {{ $fila->aDomicilio ? 'bg-primario-suave text-primario-fuerte' : 'bg-exito-suave text-exito-fuerte' }}">{{ $fila->aDomicilio ? 'Sale a domicilio · ver Entregas' : 'Lo retiran en el taller' }}</span>
                            @endif
                        </span>
                    </a>

                    @if ($tarjeta['destinos'] !== [])
                        <select aria-label="Mover {{ $fila->numero }} a otro estado"
                                x-on:change="if ($event.target.value) { $wire.mover(@js($fila->uuid), $event.target.value); $event.target.value = '' }"
                                class="sr-only focus:not-sr-only focus:block focus:w-[calc(100%-26px)] focus:mx-[13px] focus:mb-[13px] h-9 box-border px-2 text-[12.5px] text-tinta bg-white border-[1.5px] border-borde rounded-lg focus:border-primario">
                            <option value="">Mover a…</option>
                            @foreach ($tarjeta['destinos'] as $destino)
                                <option value="{{ $destino->value }}">{{ $destino === \App\Enums\EstadoPedido::Rechazado ? 'Rechazar' : $destino->etiqueta() }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
            @endforeach

            @if ($columna['tarjetas'] === [])
                <div class="px-3 py-4 border-[1.5px] border-dashed border-[#DCE7E7] rounded-xl text-center">
                    <span class="text-[12px] text-gris">Arrastrá un pedido acá</span>
                </div>
            @elseif ($columna['total'] > count($columna['tarjetas']))
                <p class="m-0 text-center text-[12px] leading-[1.4] text-gris">Se muestran {{ count($columna['tarjetas']) }} de {{ $columna['total'] }}. En la lista están todos.</p>
            @endif
        </section>
    @endforeach
</div>
