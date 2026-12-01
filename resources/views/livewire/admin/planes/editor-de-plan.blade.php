{{-- Pantalla de crear o editar un plan. `$editor` viene de ListaDePlanes::editor(). --}}
@php
    $tonos = [
        'neutro' => 'bg-superficie-clara border-borde text-tinta-suave',
        'exito' => 'bg-exito-suave border-exito-borde text-exito',
        'ambar' => 'bg-ambar-suave border-ambar-borde text-ambar-fuerte',
    ];
    $limites = [
        ['id' => 'pl-usuarios', 'propiedad' => 'usuarios', 'etiqueta' => 'Usuarios', 'ayuda' => '0 = ilimitados'],
        ['id' => 'pl-pedidos', 'propiedad' => 'pedidos', 'etiqueta' => 'Pedidos por mes', 'ayuda' => '0 = ilimitados'],
        ['id' => 'pl-maquinas', 'propiedad' => 'maquinas', 'etiqueta' => 'Máquinas', 'ayuda' => '0 = ilimitadas'],
    ];
    $visibilidad = [
        [true, 'Visible', 'El taller lo puede contratar desde su Configuración.'],
        [false, 'Oculto', 'Solo se puede asignar desde el panel. Útil para planes a la medida.'],
    ];
@endphp

<form wire:submit="guardar" novalidate class="flex flex-col gap-[13px]">
    <x-admin-planes.encabezado-de-pantalla volver="Volver a planes" accion="volver" :titulo="$editor['titulo']" :subtitulo="$editor['subtitulo']" />

    @if ($aviso)
        <x-alerta tipo="error">{{ $aviso }}</x-alerta>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)] gap-3 items-start">
        <div class="min-w-0 flex flex-col gap-3">
            <x-admin-planes.tarjeta-de-formulario>
                <span class="text-[14px] font-semibold">Datos del plan</span>

                <x-admin-planes.campo id="pl-nombre" etiqueta="Nombre del plan" nombre="nombre">
                    <x-admin-planes.entrada id="pl-nombre" wire:model.live.debounce.300ms="nombre" placeholder="Crokis Pro · Taller" autocomplete="off" :error="$errors->has('nombre')" />
                </x-admin-planes.campo>

                <x-admin-planes.campo id="pl-desc" etiqueta="Descripción corta" nombre="descripcion">
                    <textarea id="pl-desc" wire:model.live.debounce.300ms="descripcion" rows="2" placeholder="Qué incluye, en una línea"
                              class="w-full box-border px-3 py-[10px] text-[13.5px] leading-normal text-tinta bg-white border-[1.5px] rounded-[9px] outline-none resize-y placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('descripcion') ? 'border-error' : 'border-borde' }}"></textarea>
                </x-admin-planes.campo>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 items-end">
                    <x-admin-planes.campo id="pl-mes" etiqueta="Precio mensual" nombre="mensual" sin-saltos>
                        <x-admin-planes.dinero id="pl-mes" modelo="mensual" :error="$errors->has('mensual')" />
                    </x-admin-planes.campo>
                    <x-admin-planes.campo id="pl-anual" etiqueta="Precio anual" nombre="anual" sin-saltos>
                        <x-admin-planes.dinero id="pl-anual" modelo="anual" :error="$errors->has('anual')" />
                    </x-admin-planes.campo>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-[10px] px-3 py-[11px] rounded-[10px] border {{ $tonos[$editor['ahorro']['tono']] }}">
                    <span class="text-[12px] leading-[1.45] text-pretty">{{ $editor['ahorro']['texto'] }}</span>
                    @if ($editor['ahorro']['valor'])
                        <span class="flex-none text-[14px] font-bold tabular-nums">{{ $editor['ahorro']['valor'] }}</span>
                    @endif
                </div>
            </x-admin-planes.tarjeta-de-formulario>

            <x-admin-planes.tarjeta-de-formulario>
                <div class="flex flex-col gap-0.5">
                    <span class="text-[14px] font-semibold">Límites del plan</span>
                    <span class="text-[11.5px] leading-[1.45] text-gris text-pretty">Dejá el campo en 0 para que sea ilimitado.</span>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                    @foreach ($limites as $limite)
                        <x-admin-planes.campo :id="$limite['id']" :etiqueta="$limite['etiqueta']" :nombre="$limite['propiedad']" :ayuda="$limite['ayuda']">
                            <x-admin-planes.entrada :id="$limite['id']" wire:model.live.debounce.400ms="{{ $limite['propiedad'] }}" inputmode="numeric" placeholder="0" autocomplete="off" class="tabular-nums" :error="$errors->has($limite['propiedad'])" />
                        </x-admin-planes.campo>
                    @endforeach
                </div>

                <div class="flex flex-col gap-2" role="group" aria-labelledby="pl-incluye">
                    <span id="pl-incluye" class="text-[12.5px] font-medium text-tinta">Qué incluye</span>
                    @foreach ($editor['inclusiones'] as $inclusion)
                        <button type="button" role="switch" aria-checked="{{ $inclusion['activa'] ? 'true' : 'false' }}" wire:click="$toggle('{{ $inclusion['propiedad'] }}')"
                                class="flex items-center gap-[11px] px-3 py-[10px] rounded-[10px] border-[1.5px] text-left hover:border-primario {{ $inclusion['activa'] ? 'bg-superficie-clara border-primario-linea' : 'bg-white border-borde' }}">
                            <span class="w-[38px] h-[22px] flex-none p-0.5 rounded-full flex {{ $inclusion['activa'] ? 'bg-primario justify-end' : 'bg-primario-borde justify-start' }}">
                                <span class="size-[18px] rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]"></span>
                            </span>
                            <span class="flex-1 min-w-0 flex flex-col gap-px">
                                <span class="text-[13px] font-medium text-tinta">{{ $inclusion['etiqueta'] }}</span>
                                <span class="text-[11px] leading-[1.4] text-gris text-pretty">{{ $inclusion['ayuda'] }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </x-admin-planes.tarjeta-de-formulario>
        </div>

        <div class="min-w-0 flex flex-col gap-3">
            <x-admin-planes.tarjeta-de-formulario class="gap-[11px]">
                <span id="pl-visibilidad" class="text-[14px] font-semibold">Visibilidad</span>
                <div role="radiogroup" aria-labelledby="pl-visibilidad" class="flex flex-col gap-[11px]">
                    @foreach ($visibilidad as [$valor, $etiqueta, $ayuda])
                        @php($elegida = $visible === $valor)
                        <button type="button" role="radio" aria-checked="{{ $elegida ? 'true' : 'false' }}" wire:click="$set('visible', {{ $valor ? 'true' : 'false' }})"
                                class="flex items-start gap-[10px] p-3 rounded-[10px] border-[1.5px] text-left {{ $elegida ? 'bg-primario-suave border-primario' : 'bg-white border-borde' }}">
                            <span class="size-[17px] flex-none mt-0.5 rounded-full border-2 bg-white flex items-center justify-center {{ $elegida ? 'border-primario' : 'border-primario-borde' }}">
                                <span class="size-[7px] rounded-full {{ $elegida ? 'bg-primario' : 'bg-transparent' }}"></span>
                            </span>
                            <span class="flex-1 min-w-0 flex flex-col gap-px">
                                <span class="text-[13px] font-semibold text-tinta">{{ $etiqueta }}</span>
                                <span class="text-[11.5px] leading-[1.45] text-gris text-pretty">{{ $ayuda }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
                @error('visible')
                    <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
                @enderror
            </x-admin-planes.tarjeta-de-formulario>

            <x-admin-planes.tarjeta-de-formulario class="gap-[11px] border-primario-linea bg-superficie-clara">
                <span class="text-[14px] font-semibold">Cómo lo ve el taller</span>
                <div class="flex flex-col gap-[9px] p-[14px] rounded-[11px] bg-white border border-borde">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="text-[14px] font-semibold text-tinta">{{ $editor['previa']['nombre'] }}</span>
                        <span class="text-[16px] font-bold text-primario tabular-nums whitespace-nowrap">{{ $editor['previa']['precio'] }}</span>
                    </div>
                    <span class="text-[12px] leading-normal text-tinta-suave text-pretty">{{ $editor['previa']['descripcion'] }}</span>
                    <div class="flex flex-col gap-[5px] pt-[9px] border-t border-borde-suave">
                        @foreach ($editor['previa']['lista'] as $linea)
                            <span class="flex items-start gap-2">
                                <svg class="flex-none mt-0.5" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#2E9E6B" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span class="flex-1 min-w-0 text-[11.5px] leading-[1.45] text-tinta-suave text-pretty">{{ $linea }}</span>
                            </span>
                        @endforeach
                    </div>
                </div>
                @if ($editor['impacto'])
                    <div class="flex items-start gap-[9px] px-3 py-[11px] rounded-[10px] bg-ambar-suave border border-ambar-borde">
                        <x-icono nombre="alerta" tamano="14" trazo="2" class="mt-px text-ambar-fuerte" />
                        <span class="flex-1 min-w-0 text-[11.5px] leading-[1.45] text-ambar-fuerte text-pretty">{{ $editor['impacto'] }}</span>
                    </div>
                @endif
            </x-admin-planes.tarjeta-de-formulario>

            <div class="flex flex-col gap-2">
                <button type="submit" aria-disabled="{{ $editor['listo'] ? 'false' : 'true' }}"
                        class="min-h-[44px] text-white border-0 rounded-[9px] text-[14px] font-semibold shadow-boton hover:brightness-[1.08] {{ $editor['listo'] ? 'bg-primario' : 'bg-primario-borde' }}">{{ $editor['esNuevo'] ? 'Crear plan' : 'Guardar cambios' }}</button>
                <button type="button" wire:click="volver"
                        class="min-h-[40px] bg-transparent text-gris border-0 text-[12.5px] font-medium">Cancelar</button>
                @if (! $editor['esNuevo'] && ! $editor['esBase'])
                    <button type="button" wire:click="eliminar" wire:confirm="¿Eliminar este plan? Esta acción no se puede deshacer."
                            class="min-h-[40px] bg-transparent text-coral-fuerte border-0 text-[12.5px] font-medium">Eliminar plan</button>
                @endif
            </div>
        </div>
    </div>
</form>
