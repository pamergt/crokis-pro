{{-- Pantalla de crear o ajustar un cupón. `$editor` viene de ListaDeCupones::editor(). --}}
@php($bloqueado = ! $editor['esNuevo'])

<form wire:submit="guardar" novalidate class="flex flex-col gap-[13px]">
    <x-admin-planes.encabezado-de-pantalla volver="Volver a cupones" accion="volver" :titulo="$editor['titulo']" :subtitulo="$editor['subtitulo']" />

    @if ($aviso)
        <x-alerta tipo="error">{{ $aviso }}</x-alerta>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-3 items-start">
        <x-admin-planes.tarjeta-de-formulario>
            <div class="min-w-0 flex flex-col gap-[6px]">
                <label for="cp-codigo" class="text-[12.5px] font-medium text-tinta">Código</label>
                <x-admin-planes.entrada id="cp-codigo" wire:model.live.debounce.300ms="codigo" placeholder="TALLER2026" autocomplete="off" autocapitalize="characters" :readonly="$bloqueado"
                                        class="font-semibold tracking-[.05em]" :error="$editor['codigoCorto'] || $errors->has('codigo')" />
                @if ($editor['codigoCorto'] && ! $errors->has('codigo'))
                    <x-admin.error-de-campo id="cp-codigo-error">Usá al menos 4 caracteres, sin espacios.</x-admin.error-de-campo>
                @elseif ($errors->has('codigo'))
                    <x-admin.error-de-campo id="cp-codigo-error">{{ $errors->first('codigo') }}</x-admin.error-de-campo>
                @endif
            </div>

            <div class="flex flex-col gap-2">
                <span id="cp-tipo" class="text-[12.5px] font-medium text-tinta">Tipo de descuento</span>
                <div role="radiogroup" aria-labelledby="cp-tipo" class="flex flex-wrap gap-2">
                    @foreach ($editor['tipos'] as $opcion)
                        @php($elegido = $tipo === $opcion->value)
                        <button type="button" role="radio" aria-checked="{{ $elegido ? 'true' : 'false' }}" wire:click="elegirTipo('{{ $opcion->value }}')" @disabled($bloqueado)
                                class="flex-1 min-w-[120px] min-h-10 px-[13px] border-[1.5px] rounded-[9px] text-[13px] font-semibold enabled:hover:border-primario disabled:cursor-not-allowed {{ $elegido ? 'bg-primario-suave border-primario text-primario' : ($bloqueado ? 'bg-white border-borde text-gris-suave' : 'bg-white border-borde text-tinta') }}">{{ $opcion->etiqueta() }}</button>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 items-end">
                @if ($tipo === 'monto_fijo')
                    <x-admin-planes.campo wire:key="cp-valor-monto" id="cp-valor" :etiqueta="$editor['etiquetaDelValor']" nombre="monto" sin-saltos>
                        <x-admin-planes.dinero id="cp-valor" modelo="monto" :error="$errors->has('monto')" :bloqueado="$bloqueado" />
                    </x-admin-planes.campo>
                @else
                    <x-admin-planes.campo wire:key="cp-valor-entero" id="cp-valor" :etiqueta="$editor['etiquetaDelValor']" nombre="valor" sin-saltos>
                        <div class="relative flex items-center">
                            <x-admin-planes.entrada id="cp-valor" wire:model.live.debounce.400ms="valor" inputmode="numeric" autocomplete="off" :readonly="$bloqueado"
                                                    :placeholder="$tipo === 'porcentaje' ? '50' : '2'" class="font-medium tabular-nums {{ $tipo === 'porcentaje' ? 'pr-[34px]' : 'pr-[62px]' }}" :error="$errors->has('valor')" />
                            <span class="absolute right-3 text-[13.5px] text-gris pointer-events-none">{{ $tipo === 'porcentaje' ? '%' : 'meses' }}</span>
                        </div>
                    </x-admin-planes.campo>
                @endif

                <x-admin-planes.campo id="cp-limite" etiqueta="Límite de usos" nombre="limiteUsos" sin-saltos>
                    <x-admin-planes.entrada id="cp-limite" wire:model.live.debounce.400ms="limiteUsos" inputmode="numeric" placeholder="0 = sin límite" autocomplete="off" class="tabular-nums" :error="$errors->has('limiteUsos')" />
                </x-admin-planes.campo>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 items-end">
                <x-admin-planes.campo id="cp-desde" etiqueta="Válido desde" nombre="desde" sin-saltos>
                    <x-admin-planes.entrada id="cp-desde" type="date" wire:model="desde" :error="$errors->has('desde')" />
                </x-admin-planes.campo>
                <x-admin-planes.campo id="cp-hasta" etiqueta="Válido hasta" nombre="hasta" sin-saltos>
                    <x-admin-planes.entrada id="cp-hasta" type="date" wire:model="hasta" :error="$errors->has('hasta')" />
                </x-admin-planes.campo>
            </div>

            <div class="flex flex-col gap-2">
                <span id="cp-planes" class="text-[12.5px] font-medium text-tinta">Planes donde aplica</span>
                <div role="group" aria-labelledby="cp-planes" class="flex flex-wrap gap-2">
                    @foreach ($editor['disponibles'] as $plan)
                        @php($elegido = in_array($plan->uuid, $planes, true))
                        <button type="button" role="checkbox" aria-checked="{{ $elegido ? 'true' : 'false' }}" wire:click="alternarPlan('{{ $plan->uuid }}')"
                                class="min-h-[38px] px-[13px] border-[1.5px] rounded-full text-[12.5px] hover:border-primario {{ $elegido ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">{{ $plan->nombre }}</button>
                    @endforeach
                </div>
                @error('planes')
                    <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
                @enderror
            </div>
        </x-admin-planes.tarjeta-de-formulario>

        <div class="min-w-0 flex flex-col gap-3">
            <x-admin-planes.tarjeta-de-formulario gap="gap-[11px]" resaltada>
                <span class="text-[14px] font-semibold">Qué va a pasar</span>
                <div class="flex flex-col gap-[9px] p-[13px] rounded-[11px] bg-white border border-borde">
                    <span class="text-[15px] font-bold tracking-[.06em] text-primario [overflow-wrap:anywhere]">{{ $editor['previa']['codigo'] }}</span>
                    <span class="text-[12.5px] leading-normal text-tinta-suave text-pretty">{{ $editor['previa']['texto'] }}</span>
                    <div class="flex items-baseline justify-between gap-[10px] pt-[9px] border-t border-borde-suave">
                        <span class="text-[11.5px] text-gris">{{ $editor['previa']['etiqueta'] }}</span>
                        <span class="text-[15px] font-bold text-tinta tabular-nums">{{ $editor['previa']['monto'] }}</span>
                    </div>
                </div>
            </x-admin-planes.tarjeta-de-formulario>

            <div class="flex flex-col gap-2">
                <button type="submit" aria-disabled="{{ $editor['listo'] ? 'false' : 'true' }}"
                        class="min-h-[44px] text-white border-0 rounded-[9px] text-[14px] font-semibold shadow-boton hover:brightness-[1.08] {{ $editor['listo'] ? 'bg-primario' : 'bg-primario-borde' }}">{{ $editor['esNuevo'] ? 'Crear cupón' : 'Guardar cambios' }}</button>
                <button type="button" wire:click="volver"
                        class="min-h-[40px] bg-transparent text-gris border-0 text-[12.5px] font-medium">Cancelar</button>
            </div>
        </div>
    </div>
</form>
