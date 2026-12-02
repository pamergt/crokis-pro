{{--
    Panel «Registrar gasto»: velo sobre la columna de contenido (con la barra superior), panel de
    521 px a la derecha (520 del diseño más su borde) (de ancho completo en móvil) con encabezado, cuerpo con scroll y pie.
    Mismo molde que «Registrar pago». Las reglas de cada campo y sus mensajes salen de RegistradorDeGastos.
--}}
<div class="absolute inset-0 z-[60] flex justify-end leading-[normal]" x-data x-on:keydown.escape.window="$wire.cerrar()">
    <div class="absolute inset-0 bg-tinta/[.34]" wire:click="cerrar" aria-hidden="true"></div>

    <form wire:submit="guardar" novalidate role="dialog" aria-modal="true" aria-labelledby="gs-titulo" tabindex="-1"
          x-trap.noautofocus="true" x-init="$nextTick(() => $el.focus())"
          class="relative w-full lg:w-[521px] max-w-full h-full flex flex-col bg-white border-l border-borde shadow-[-18px_0_44px_rgba(18,51,58,.18)] outline-none">
        <div class="flex-none flex items-start gap-3 px-[22px] py-5 border-b border-borde">
            <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                <h2 id="gs-titulo" class="m-0 text-[18px] font-semibold tracking-[-.01em]">Registrar gasto</h2>
                <p class="m-0 text-[12.5px] leading-[1.45] text-gris text-pretty">Anotá lo que salió de caja: insumos, renta, servicios, nómina…</p>
            </div>
            <button type="button" wire:click="cerrar" aria-label="Cerrar"
                    class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[10px] text-tinta-suave hover:border-primario">
                <x-icono nombre="cerrar" tamano="17" trazo="2.2" />
            </button>
        </div>

        <div class="flex-1 min-h-0 overflow-auto px-[22px] py-5 flex flex-col gap-4">
            <div class="flex flex-col gap-[7px]">
                <label for="gs-concepto" class="text-[13px] font-medium text-tinta">Concepto</label>
                <input id="gs-concepto" type="text" wire:model="concepto" maxlength="160" autocomplete="off" placeholder="Ej.: Tinta plastisol blanca, 4 galones"
                       aria-invalid="{{ $errors->has('concepto') ? 'true' : 'false' }}" @if ($errors->has('concepto')) aria-describedby="gs-concepto-error" @endif
                       class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('concepto') ? 'border-error' : 'border-borde' }}">
                @error('concepto')
                    <p id="gs-concepto-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                <div class="min-w-0 flex flex-col gap-[7px]">
                    <label for="gs-monto" class="text-[13px] font-medium text-tinta">Monto</label>
                    <x-campo-dinero modelo="montoCentavos" id="gs-monto" class="h-[46px]! px-[13px]!" />
                </div>
                <div class="min-w-0 flex flex-col gap-[7px]">
                    <label for="gs-fecha" class="text-[13px] font-medium text-tinta">Fecha del gasto</label>
                    <input id="gs-fecha" type="date" wire:model="fecha" max="{{ $hoy }}"
                           aria-invalid="{{ $errors->has('fecha') ? 'true' : 'false' }}" @if ($errors->has('fecha')) aria-describedby="gs-fecha-error" @endif
                           class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none focus:border-primario focus:shadow-foco {{ $errors->has('fecha') ? 'border-error' : 'border-borde' }}">
                    @error('fecha')
                        <p id="gs-fecha-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="gs-categoria-titulo">
                <span id="gs-categoria-titulo" class="text-[13px] font-medium text-tinta">Categoría</span>
                <div class="flex flex-wrap gap-2">
                    @foreach ($categorias as $opcion)
                        <label wire:key="categoria-{{ $opcion->value }}"
                               class="relative flex items-center min-h-10 px-[13px] bg-white border-[1.5px] border-borde rounded-full text-[13px] text-tinta cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:checked]:text-primario has-[:checked]:font-semibold has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                            <input type="radio" name="gs-categoria" value="{{ $opcion->value }}" wire:model.live="categoria" class="sr-only">
                            {{ $opcion->etiqueta() }}
                        </label>
                    @endforeach
                </div>
                <p class="m-0 text-[12.5px] leading-[1.45] text-gris" aria-live="polite">{{ $elegida->ejemplos() }}</p>
                @error('categoria')
                    <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-[7px]">
                <label for="gs-proveedor" class="text-[13px] font-medium text-tinta">Proveedor (opcional)</label>
                <input id="gs-proveedor" type="text" wire:model="proveedor" maxlength="120" autocomplete="off" placeholder="Ej.: Distribuidora Textil"
                       aria-invalid="{{ $errors->has('proveedor') ? 'true' : 'false' }}" @if ($errors->has('proveedor')) aria-describedby="gs-proveedor-error" @endif
                       class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('proveedor') ? 'border-error' : 'border-borde' }}">
                @error('proveedor')
                    <p id="gs-proveedor-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-[7px]">
                <label for="gs-nota" class="text-[13px] font-medium text-tinta">Nota (opcional)</label>
                <textarea id="gs-nota" wire:model="nota" rows="3" maxlength="255" placeholder="Algo que quieras recordar de este gasto"
                          aria-invalid="{{ $errors->has('nota') ? 'true' : 'false' }}" @if ($errors->has('nota')) aria-describedby="gs-nota-error" @endif
                          class="w-full box-border px-[13px] py-[11px] text-[15px] leading-[1.45] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none resize-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('nota') ? 'border-error' : 'border-borde' }}"></textarea>
                @error('nota')
                    <p id="gs-nota-error" class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="flex-none flex gap-[10px] px-[22px] pt-4 pb-5 border-t border-borde">
            <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                    class="flex-1 min-h-12 bg-primario text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:opacity-70">Guardar gasto</button>
            <button type="button" wire:click="cerrar"
                    class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
        </div>
    </form>
</div>
