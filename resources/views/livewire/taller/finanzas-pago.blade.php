{{--
    Panel «Registrar pago»: velo sobre la columna de contenido (con la barra superior), panel de
    521 px a la derecha (520 del diseño más su borde) (de ancho completo en móvil) con encabezado, cuerpo con scroll y pie.
    Todo lo que se calcula (resumen, sugerencias, saldo que quedaría, aviso de pago de más) llega
    ya hecho del servidor: el monto que se escribe viaja al servidor poco después de cada cambio.
--}}
@use('App\Services\Finanzas\Quetzal')
@use('App\Services\Finanzas\VistaPreviaDelCobro')

<div class="absolute inset-0 z-[60] flex justify-end leading-[normal]" x-data x-on:keydown.escape.window="$wire.cerrar()">
    <div class="absolute inset-0 bg-tinta/[.34]" wire:click="cerrar" aria-hidden="true"></div>

    <form wire:submit="guardar" novalidate role="dialog" aria-modal="true" aria-labelledby="fz-titulo" tabindex="-1"
          x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
          class="relative w-full lg:w-[521px] max-w-full h-full flex flex-col bg-white border-l border-borde shadow-[-18px_0_44px_rgba(18,51,58,.18)] outline-none">
        <div class="flex-none flex items-start gap-3 px-[22px] py-5 border-b border-borde">
            <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                <h2 id="fz-titulo" class="m-0 text-[18px] font-semibold tracking-[-.01em]">Registrar pago</h2>
                @if ($cobro)
                    <p class="m-0 text-[12.5px] leading-[1.45] text-gris [overflow-wrap:anywhere]">{{ $cobro->resumen() }}</p>
                @endif
            </div>
            <button type="button" wire:click="cerrar" aria-label="Cerrar"
                    class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[10px] text-tinta-suave hover:border-primario">
                <x-icono nombre="cerrar" tamano="17" trazo="2.2" />
            </button>
        </div>

        <div class="flex-1 min-h-0 overflow-auto px-[22px] py-5 flex flex-col gap-4">
            @if ($opciones === [])
                <p class="m-0 text-[14px] leading-[1.5] text-gris text-pretty">Todavía no hay pedidos para cobrar. Cuando registres uno, acá vas a poder anotar su anticipo y sus abonos.</p>
                @can('pedidos.gestionar')
                    <a href="{{ route('taller.pedidos.crear') }}" class="self-start text-[14px] font-semibold">Crear un pedido</a>
                @endcan
            @else
                <div class="flex flex-col gap-[7px]">
                    <label for="fz-pedido" class="text-[13px] font-medium text-tinta">Pedido</label>
                    <select id="fz-pedido" wire:model.live="pedido"
                            class="w-full h-[46px] box-border px-3 text-[15px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none focus:border-primario focus:shadow-foco">
                        @unless ($cobro)
                            <option value="" selected disabled>Elegí un pedido</option>
                        @endunless
                        @foreach ($opciones as $opcion)
                            <option value="{{ $opcion['uuid'] }}" @selected($opcion['uuid'] === $pedido)>{{ $opcion['numero'] }}</option>
                        @endforeach
                    </select>
                    @error('pedido')
                        <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            @if ($cobro)
                <dl class="m-0 flex flex-col gap-[10px] p-[15px] rounded-xl bg-superficie-clara border border-borde">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-[13px] text-gris">Monto del pedido</dt>
                        <dd class="m-0 text-[13px] font-semibold text-tinta tabular-nums">{{ Quetzal::exacto($cobro->saldo->totalCentavos) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-[13px] text-gris">Ya abonado</dt>
                        <dd class="m-0 text-[13px] font-semibold text-tinta tabular-nums">{{ Quetzal::exacto($cobro->saldo->abonadoCentavos) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 pt-[10px] border-t border-borde">
                        <dt class="text-[14px] text-tinta">Saldo pendiente</dt>
                        <dd class="m-0 text-[14px] font-bold text-primario tabular-nums">{{ Quetzal::exacto($cobro->saldo->saldoCentavos()) }}</dd>
                    </div>
                </dl>

                <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="fz-tipo-titulo">
                    <span id="fz-tipo-titulo" class="text-[13px] font-medium text-tinta">Tipo de cobro</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($tipos as $opcion)
                            <label wire:key="tipo-{{ $opcion['valor'] }}"
                                   class="group/tipo relative flex flex-col items-start gap-0.5 min-h-[52px] flex-[1_1_140px] px-[13px] py-[9px] bg-white border-[1.5px] border-borde rounded-[10px] cursor-pointer text-left hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                                <input type="radio" name="fz-tipo" value="{{ $opcion['valor'] }}" wire:model.live="tipo" class="sr-only">
                                <span class="text-[13.5px] font-semibold text-tinta group-has-[:checked]/tipo:text-primario">{{ $opcion['etiqueta'] }}</span>
                                <span class="text-[11.5px] text-gris tabular-nums">{{ $opcion['pista'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                    <div class="min-w-0 flex flex-col gap-[7px]" x-on:input.debounce.250ms="$wire.$refresh()">
                        <label for="fz-monto" class="text-[13px] font-medium text-tinta">Monto recibido</label>
                        <x-campo-dinero modelo="montoCentavos" id="fz-monto" class="h-[46px]! px-[13px]!" />
                    </div>
                    <div class="min-w-0 flex flex-col gap-[7px]">
                        <label for="fz-fecha" class="text-[13px] font-medium text-tinta">Fecha del pago</label>
                        <input id="fz-fecha" type="date" wire:model="fecha" max="{{ $hoy }}"
                               aria-invalid="{{ $errors->has('fecha') ? 'true' : 'false' }}" @if ($errors->has('fecha')) aria-describedby="fz-fecha-error" @endif
                               class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none focus:border-primario focus:shadow-foco {{ $errors->has('fecha') ? 'border-error' : 'border-borde' }}">
                        @error('fecha')
                            <p id="fz-fecha-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="fz-forma-titulo">
                    <span id="fz-forma-titulo" class="text-[13px] font-medium text-tinta">Forma de pago</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($medios as $opcion)
                            <label wire:key="forma-{{ $opcion->value }}"
                                   class="relative flex items-center min-h-10 px-[13px] bg-white border-[1.5px] border-borde rounded-full text-[13px] text-tinta cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:checked]:text-primario has-[:checked]:font-semibold has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                                <input type="radio" name="fz-forma" value="{{ $opcion->value }}" wire:model.live="forma" class="sr-only">
                                {{ $opcion->etiqueta() }}
                            </label>
                        @endforeach
                    </div>
                    @error('forma')
                        <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-[7px]">
                    <label for="fz-ref" class="text-[13px] font-medium text-tinta">Referencia</label>
                    <input id="fz-ref" type="text" wire:model="referencia" maxlength="120" autocomplete="off" placeholder="{{ $medio->ayudaDeReferencia() }}"
                           aria-invalid="{{ $errors->has('referencia') ? 'true' : 'false' }}" @if ($errors->has('referencia')) aria-describedby="fz-ref-error" @endif
                           class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('referencia') ? 'border-error' : 'border-borde' }}">
                    @error('referencia')
                        <p id="fz-ref-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                    @enderror
                </div>

                @php
                    $caja = [
                        VistaPreviaDelCobro::TONO_EXCEDE => 'bg-coral-suave border-coral-borde text-coral-fuerte',
                        VistaPreviaDelCobro::TONO_SALDADO => 'bg-exito-suave border-exito-borde text-exito',
                        VistaPreviaDelCobro::TONO_PENDIENTE => 'bg-[#FFFDF8] border-ambar-borde text-ambar-fuerte',
                    ][$vistaPrevia->tono];
                @endphp
                <div class="flex flex-col gap-[11px] p-[15px] rounded-xl border-[1.5px] {{ $caja }}" aria-live="polite">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-[13px] text-tinta-suave">Saldo después de este pago</span>
                        <span class="text-[19px] font-bold tabular-nums">{{ Quetzal::exacto($vistaPrevia->saldoFinalCentavos) }}</span>
                    </div>
                    <div class="flex items-start gap-[9px]">
                        <svg class="flex-none mt-0.5" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            @if ($vistaPrevia->excede)
                                <path d="M12 3 2.5 20h19z"></path><path d="M12 9v5M12 17h.01"></path>
                            @else
                                <path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18"></path><path d="M12 11v5M12 8h.01"></path>
                            @endif
                        </svg>
                        <span class="text-[12.5px] leading-[1.45] text-pretty">{{ $vistaPrevia->aviso }}</span>
                    </div>
                </div>

                <div class="flex flex-col gap-[10px] p-[15px] rounded-xl border border-borde">
                    <span class="text-[14px] font-semibold">Abonos ya registrados</span>
                    @foreach ($cobro->abonos as $abono)
                        <div wire:key="abono-{{ $abono->uuid }}" class="flex flex-col gap-[10px] {{ $loop->first ? '' : 'pt-[10px] border-t border-borde-suave' }}">
                            <div class="flex items-center gap-3">
                                <span class="size-7 flex-none rounded-lg flex items-center justify-center {{ $abono->anulado ? 'bg-superficie' : 'bg-exito-suave' }}">
                                    @if ($abono->anulado)
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8FA3A6" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg>
                                    @else
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#2E9E6B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                    @endif
                                </span>
                                <div class="flex-1 min-w-0 flex flex-col gap-px">
                                    <span class="text-[13px] font-medium {{ $abono->anulado ? 'text-gris line-through' : 'text-tinta' }}">{{ $abono->concepto }}</span>
                                    <span class="text-[11.5px] text-gris">{{ $abono->detalle }}</span>
                                    @if ($abono->anulado)
                                        <span class="text-[11.5px] text-coral-fuerte [overflow-wrap:anywhere]">Anulado el {{ $abono->anuladoEl }} · {{ $abono->motivoDeAnulacion }}</span>
                                    @endif
                                </div>
                                <div class="flex-none flex flex-col items-end">
                                    <span class="text-[13.5px] font-semibold tabular-nums {{ $abono->anulado ? 'text-gris line-through' : 'text-tinta' }}">{{ Quetzal::exacto($abono->montoCentavos) }}</span>
                                    @if (! $abono->anulado && $anulando !== $abono->uuid)
                                        <button type="button" wire:click="pedirAnulacion('{{ $abono->uuid }}')" aria-label="Anular el pago {{ $abono->concepto }} de {{ Quetzal::exacto($abono->montoCentavos) }}"
                                                class="min-h-11 lg:min-h-8 -mr-2 px-2 text-[11.5px] font-medium text-coral-fuerte hover:underline">Anular</button>
                                    @endif
                                </div>
                            </div>

                            @if ($anulando === $abono->uuid)
                                <div class="flex flex-col gap-2 p-3 rounded-[10px] bg-coral-suave border border-coral-borde">
                                    <label for="fz-motivo" class="text-[12.5px] font-medium text-tinta">¿Por qué anulás este pago?</label>
                                    <input id="fz-motivo" type="text" wire:model="motivo" maxlength="255" autocomplete="off" placeholder="Ej.: Se registró dos veces por error"
                                           x-init="$el.focus()" x-on:keydown.enter.prevent="$wire.confirmarAnulacion()"
                                           aria-invalid="{{ $errors->has('motivo') ? 'true' : 'false' }}" @if ($errors->has('motivo')) aria-describedby="fz-motivo-error" @endif
                                           class="w-full h-[42px] box-border px-3 text-[14px] text-tinta bg-white border-[1.5px] rounded-[9px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('motivo') ? 'border-error' : 'border-borde' }}">
                                    @error('motivo')
                                        <p id="fz-motivo-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                                    @enderror
                                    <div class="flex gap-2">
                                        <button type="button" wire:click="confirmarAnulacion" wire:loading.attr="disabled" wire:target="confirmarAnulacion"
                                                class="flex-1 min-h-11 bg-error text-white rounded-[9px] text-[13.5px] font-semibold hover:brightness-[1.08] disabled:opacity-70">Anular pago</button>
                                        <button type="button" wire:click="cancelarAnulacion"
                                                class="flex-none min-h-11 px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-medium hover:border-primario">Cancelar</button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                    @if ($cobro->abonos === [])
                        <span class="text-[12.5px] text-gris">Este pedido todavía no tiene ningún abono.</span>
                    @endif
                </div>
            @elseif ($opciones !== [])
                <p class="m-0 text-[14px] leading-[1.5] text-gris text-pretty">Ese pedido ya no está disponible. Elegí otro de la lista.</p>
            @endif
        </div>

        <div class="flex-none flex gap-[10px] px-[22px] pt-4 pb-5 border-t border-borde">
            @if ($cobro)
                <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                        class="flex-1 min-h-12 text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:opacity-70 {{ $montoCentavos > 0 ? 'bg-primario' : 'bg-primario-borde' }}">Guardar pago</button>
                <button type="button" wire:click="cerrar"
                        class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
            @else
                <button type="button" wire:click="cerrar"
                        class="flex-1 min-h-12 bg-white text-tinta border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-semibold hover:border-primario">Cerrar</button>
            @endif
        </div>
    </form>
</div>
