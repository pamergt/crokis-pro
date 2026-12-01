{{--
    Configuración → Transportistas: la lista global de Entregas. Encender y
    apagar es del modo edición; agregar y editar uno tiene su propia ventana.
    El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="min-w-0 flex flex-col gap-3" x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">

    @if ($editando)
        <x-admin-configuracion.avisos-de-edicion />
    @endif

    @if ($aviso)
        <x-admin-configuracion.aviso tipo="error">{{ $aviso }}</x-admin-configuracion.aviso>
    @endif

    <x-admin-configuracion.nota>{{ $disponibles }} de {{ $total }} transportistas están disponibles para los talleres. Lo que apagués acá desaparece del selector de envío en todos los talleres, pero los envíos ya registrados con ese transportista conservan su guía.</x-admin-configuracion.nota>

    <div class="flex flex-col gap-2">
        @foreach ($lista as $transportista)
            @php
                $disponible = $estados[$transportista->clave] ?? $transportista->activo;
                $detalle = collect([$transportista->cobertura, $transportista->rastreo])->filter()->implode(' · ');
                $talleresQueLoUsan = $transportista->talleres_count;
            @endphp

            <div wire:key="transportista-{{ $transportista->clave }}"
                 class="flex flex-wrap items-center gap-3 px-[14px] py-[13px] rounded-[11px] border-[1.5px] {{ $disponible ? 'bg-white border-borde' : 'bg-superficie-clara border-borde-suave' }}">
                <x-admin-configuracion.interruptor :encendido="$disponible" :habilitado="$editando && ! $transportista->es_fijo" :etiqueta="$transportista->nombre"
                                                   wire:click="alternar('{{ $transportista->clave }}')" />

                <div class="flex-1 min-w-[180px] flex flex-col gap-[3px]">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[13px] font-semibold text-tinta">{{ $transportista->nombre }}</span>
                        <x-admin-configuracion.clave>{{ $transportista->prefijo_guia ?: 'Sin prefijo' }}</x-admin-configuracion.clave>
                        @if ($transportista->es_fijo)
                            <span class="text-[10.5px] font-semibold text-gris">Siempre disponible</span>
                        @endif
                    </div>
                    @if ($detalle !== '')
                        <span class="text-[11.5px] leading-[1.45] text-gris text-pretty">{{ $detalle }}</span>
                    @endif
                </div>

                {{-- En móvil esta franja baja a la línea de abajo, con el botón de editar al lado. --}}
                <div class="flex-none flex items-center gap-3">
                    <div class="flex flex-col items-end gap-0.5">
                        <span class="px-[9px] py-[3px] rounded-full text-[10.5px] font-semibold whitespace-nowrap {{ $disponible ? 'bg-exito-suave text-exito-fuerte' : 'bg-superficie text-gris' }}">{{ $disponible ? 'Disponible' : 'Oculto' }}</span>
                        <span class="text-[10.5px] text-gris tabular-nums whitespace-nowrap">{{ $talleresQueLoUsan === 1 ? '1 taller lo usa' : $talleresQueLoUsan.' talleres lo usan' }}</span>
                    </div>

                    <button type="button" wire:click="editarTransportista('{{ $transportista->clave }}')" @disabled(! $editando) aria-label="Editar {{ $transportista->nombre }}"
                            class="size-[44px] lg:size-[34px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-lg enabled:text-primario enabled:hover:border-primario text-gris-suave disabled:cursor-not-allowed">
                        <x-icono nombre="lapiz" tamano="14" trazo="2" />
                    </button>
                </div>
            </div>
        @endforeach
    </div>

    @if ($lista->isEmpty())
        <x-admin-configuracion.sin-resultados titulo="Ningún transportista coincide" />
    @endif

    <button type="button" wire:click="agregar" @disabled(! $editando)
            class="flex items-center justify-center gap-2 min-h-[44px] bg-superficie border-[1.5px] border-dashed border-primario-borde rounded-[10px] text-[13px] font-semibold enabled:text-primario enabled:hover:border-primario enabled:hover:bg-primario-suave text-gris disabled:cursor-not-allowed">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
        Agregar transportista
    </button>

    <x-admin-configuracion.pie :editando="$editando" :puede-gestionar="$puedeGestionar" :talleres="$talleres" />

    @if ($ventana)
        @include('livewire.admin.configuracion.transportistas.ventana')
    @endif
</div>
