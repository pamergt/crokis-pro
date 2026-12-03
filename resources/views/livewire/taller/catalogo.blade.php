{{--
    Catálogo → lista: chips por categoría, buscador y los servicios agrupados.
    Tres estados: con datos, sin catálogo (vacío) y sin resultados de la búsqueda.
    El skeleton de carga está en catalogo-cargando.blade.php. «Copiar de otra
    sucursal» (botón y ventana) solo existe para quien puede gestionar el
    catálogo y tiene otra sucursal desde la cual copiar.
--}}
<div>
    <div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
        <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-[18px]">

            @if ($aviso)
                <x-alerta tipo="exito">{{ $aviso }}</x-alerta>
            @endif

            @if ($hayServicios)
                <div class="flex flex-col gap-[14px]">
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="flex-[1_1_260px] min-w-[200px] relative flex items-center">
                            <svg class="absolute left-[13px] pointer-events-none text-gris" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg>
                            <input type="text" wire:model.live.debounce.250ms="busqueda" placeholder="Buscá por servicio o sustrato" aria-label="Buscar en el catálogo" autocomplete="off" maxlength="120"
                                   class="w-full h-11 box-border pl-[38px] pr-[13px] text-[14.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco">
                        </div>

                        @if ($puedeCopiar)
                            <x-boton variante="secundario" wire:click="abrirCopia" wire:loading.attr="disabled" wire:target="abrirCopia" class="w-full lg:w-auto min-h-11! px-[18px]! max-lg:order-last">
                                <x-catalogo.icono-copiar />
                                Copiar de otra sucursal
                            </x-boton>
                        @endif

                        @if ($puedeGestionar)
                            <x-boton :href="route('taller.catalogo.servicio.nuevo')" class="w-full lg:w-auto min-h-11! px-[18px]!">
                                <x-icono nombre="mas" tamano="17" trazo="2.2" />
                                Agregar servicio
                            </x-boton>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-[10px]">
                        @foreach ($chips as $chip)
                            @php($activo = $chip['uuid'] === $elegida)
                            <button type="button" wire:click="$set('categoria', '{{ $chip['uuid'] }}')" aria-pressed="{{ $activo ? 'true' : 'false' }}"
                                    class="relative flex items-center gap-[7px] min-h-[38px] px-[13px] border-[1.5px] rounded-full text-[13px] hover:border-primario max-lg:after:absolute max-lg:after:inset-x-0 max-lg:after:-inset-y-[3px] {{ $activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
                                {{ $chip['etiqueta'] }}
                                <span class="text-[12px] {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $chip['cuenta'] }}</span>
                            </button>
                        @endforeach
                    </div>

                    <div class="flex items-start gap-[11px] px-[15px] py-[13px] rounded-xl bg-primario-suave border border-primario-linea">
                        <svg class="flex-none mt-px text-primario" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
                        <span class="text-[13px] leading-[1.5] text-primario-fuerte text-pretty">Lo que definás acá es lo que se usa para cotizar: al armar una cotización solo elegís el servicio y la cantidad, y el precio sale de estas escalas.</span>
                    </div>
                </div>

                {{-- Escritorio: tabla agrupada por categoría --}}
                <div class="hidden lg:block border border-borde rounded-2xl overflow-auto">
                    <div class="min-w-[836px] grid grid-cols-[minmax(240px,2fr)_170px_130px_190px] gap-[14px] px-[18px] py-3 bg-superficie border-b border-borde">
                        @foreach (['Servicio' => 'text-left', 'Precio unitario' => 'text-right', 'Producción' => 'text-left', 'Estado' => 'text-right'] as $titulo => $alineacion)
                            <span class="text-[11.5px] font-semibold tracking-[.08em] uppercase text-gris {{ $alineacion }}">{{ $titulo }}</span>
                        @endforeach
                    </div>

                    @foreach ($grupos as $grupo)
                        <div class="min-w-[836px] flex items-baseline gap-[10px] px-[18px] py-[10px] bg-superficie-clara border-b border-borde-suave">
                            <span class="text-[13px] font-semibold text-primario">{{ $grupo['categoria'] }}</span>
                            <span class="text-[11.5px] text-gris">{{ $grupo['meta'] }} · {{ $grupo['metaActivos'] }}</span>
                        </div>

                        @foreach ($grupo['servicios'] as $servicio)
                            <div wire:key="fila-{{ $servicio['uuid'] }}"
                                 class="relative min-w-[836px] grid grid-cols-[minmax(240px,2fr)_170px_130px_190px] gap-[14px] items-center px-[18px] py-[14px] border-b border-borde-suave hover:bg-superficie-clara {{ $servicio['activo'] ? '' : 'opacity-[.72]' }}">
                                <span class="min-w-0 flex flex-col gap-[3px]">
                                    <a href="{{ route('taller.catalogo.servicio', $servicio['uuid']) }}"
                                       class="text-[14px] font-semibold text-tinta hover:text-tinta leading-[1.3] no-underline after:absolute after:inset-0">{{ $servicio['nombre'] }}</a>
                                    <span class="text-[12px] text-gris">{{ $servicio['sustrato'] }}</span>
                                </span>
                                <span class="min-w-0 flex flex-col gap-0.5 text-right">
                                    <span class="text-[13.5px] font-semibold text-tinta tabular-nums">{{ $servicio['rango'] }}</span>
                                    <span class="text-[11.5px] text-gris">{{ $servicio['escalas'] }}</span>
                                </span>
                                <span class="text-[13px] text-tinta-suave whitespace-nowrap">{{ $servicio['tiempo'] }}</span>
                                <span class="flex items-center justify-end gap-3">
                                    <x-pildora :bg="$servicio['estado']['bg']" :fg="$servicio['estado']['fg']" class="text-[11.5px]!">{{ $servicio['estado']['texto'] }}</x-pildora>
                                    @if ($puedeGestionar)
                                        <button type="button" wire:click="alternarActivo('{{ $servicio['uuid'] }}')" wire:loading.attr="disabled" wire:target="alternarActivo('{{ $servicio['uuid'] }}')"
                                                role="switch" aria-checked="{{ $servicio['activo'] ? 'true' : 'false' }}" aria-label="{{ ($servicio['activo'] ? 'Pausar ' : 'Activar ').$servicio['nombre'] }}"
                                                class="relative z-[1] w-[42px] h-6 flex-none p-0.5 border-0 rounded-full flex {{ $servicio['activo'] ? 'bg-primario justify-end' : 'bg-primario-borde justify-start' }}">
                                            <span class="size-5 rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]"></span>
                                        </button>
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    @endforeach

                    @if ($sinResultados)
                        <div class="flex flex-col items-center gap-[6px] px-5 py-[38px] text-center">
                            <span class="text-[14.5px] font-semibold text-tinta">Ningún servicio coincide</span>
                            <span class="text-[13px] text-gris">Probá con otra técnica o borrá lo que escribiste en el buscador.</span>
                        </div>
                    @endif
                </div>

                {{-- Móvil: una tarjeta por servicio --}}
                <div class="lg:hidden flex flex-col gap-[10px]">
                    @foreach ($grupos as $grupo)
                        <div class="flex items-baseline gap-[9px] pt-1 px-0.5 pb-0.5">
                            <span class="text-[13px] font-semibold text-primario">{{ $grupo['categoria'] }}</span>
                            <span class="text-[11.5px] text-gris">{{ $grupo['meta'] }}</span>
                        </div>

                        @foreach ($grupo['servicios'] as $servicio)
                            <a wire:key="tarjeta-{{ $servicio['uuid'] }}" href="{{ route('taller.catalogo.servicio', $servicio['uuid']) }}"
                               class="flex flex-col gap-[10px] p-[14px] border border-borde rounded-[14px] no-underline text-tinta hover:text-tinta {{ $servicio['activo'] ? '' : 'opacity-[.72]' }}">
                                <span class="flex items-start justify-between gap-[10px]">
                                    <span class="min-w-0 flex flex-col gap-[3px]">
                                        <span class="text-[14.5px] font-semibold text-tinta leading-[1.3]">{{ $servicio['nombre'] }}</span>
                                        <span class="text-[12.5px] text-gris">{{ $servicio['sustrato'] }}</span>
                                    </span>
                                    <x-pildora :bg="$servicio['estado']['bg']" :fg="$servicio['estado']['fg']" class="flex-none text-[11.5px]!">{{ $servicio['estado']['texto'] }}</x-pildora>
                                </span>
                                <span class="flex items-center justify-between gap-[10px] pt-[10px] border-t border-borde-suave">
                                    <span class="text-[12.5px] text-tinta-suave">{{ $servicio['tiempo'] }} de producción</span>
                                    <span class="text-[13.5px] font-semibold text-tinta tabular-nums">{{ $servicio['rango'] }}</span>
                                </span>
                            </a>
                        @endforeach
                    @endforeach

                    @if ($sinResultados)
                        <div class="flex flex-col items-center gap-[6px] px-4 py-8 border border-borde rounded-[14px] text-center">
                            <span class="text-[14.5px] font-semibold text-tinta">Ningún servicio coincide</span>
                            <span class="text-[13px] text-gris">Probá con otra técnica o borrá lo que escribiste.</span>
                        </div>
                    @endif
                </div>
            @else
                <div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
                    <div class="relative size-28 flex items-center justify-center text-primario">
                        <div class="absolute inset-0 rounded-full bg-superficie"></div>
                        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
                        <x-icono nombre="catalogo" tamano="52" trazo="1.7" class="relative" />
                    </div>

                    <div class="flex flex-col gap-2 max-w-[450px]">
                        <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">Tu catálogo está vacío</h2>
                        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">Agregá los servicios que ya vendés con sus escalas de precio. Después cotizás en segundos: elegís el servicio, ponés la cantidad y Crokis calcula el resto.</p>
                    </div>

                    @if ($puedeGestionar)
                        <div class="flex flex-wrap items-center justify-center gap-3">
                            <x-boton :href="route('taller.catalogo.servicio.nuevo')" class="min-h-12! px-[22px]! text-[15px]!">Agregá tu primer servicio</x-boton>

                            @if ($puedeCopiar)
                                <x-boton variante="secundario" wire:click="abrirCopia" wire:loading.attr="disabled" wire:target="abrirCopia" class="min-h-12! px-[22px]! text-[15px]!">
                                    <x-catalogo.icono-copiar />
                                    Copiar de otra sucursal
                                </x-boton>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($copiando && $puedeCopiar)
        @include('livewire.taller.catalogo-copia')
    @endif
</div>
