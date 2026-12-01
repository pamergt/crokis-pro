{{--
    Soporte: un ticket. Cabecera con estado y asignación, el hilo y la respuesta
    a la izquierda, y las fichas del taller y del ticket a la derecha.

    La búsqueda de la topbar no filtra acá: con Enter lleva a la bandeja con ese texto.
--}}
@php($selectCabecera = 'flex-[1_1_100%] lg:flex-none h-[42px] px-[11px] text-[13px] font-medium text-tinta bg-white border-[1.5px] border-borde rounded-[9px] outline-none enabled:cursor-pointer focus:border-primario disabled:bg-superficie-clara disabled:text-gris disabled:opacity-70')

<x-admin-soporte.pagina x-data
    x-on:keydown.enter.window="if ($event.target.closest('[role=search]')) { $event.preventDefault(); $wire.buscarEnLaBandeja($event.target.value) }">

    <div class="flex flex-col gap-[14px]">
        <div class="flex flex-col gap-[11px] pb-[13px] border-b border-borde">
            <a href="{{ route('admin.soporte') }}" wire:navigate
               class="relative flex items-center gap-[6px] self-start text-[12.5px] font-medium text-primario no-underline after:absolute after:inset-x-0 after:-inset-y-[14px] after:content-['']">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                Volver a la bandeja
            </a>

            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex flex-col gap-[5px]">
                    <div class="flex flex-wrap items-center gap-[9px]">
                        <span class="text-[12px] font-semibold text-primario tabular-nums">{{ $ticket->numeroVisible() }}</span>
                        <x-admin-soporte.estado :estado="$ticket->estado" variante="detalle" />
                        <x-admin-soporte.prioridad :prioridad="$ticket->prioridad">Prioridad {{ mb_strtolower($ticket->prioridad->etiqueta()) }}</x-admin-soporte.prioridad>
                    </div>
                    <h2 class="m-0 text-[18px] lg:text-[21px] font-semibold tracking-[-.01em] text-pretty [overflow-wrap:anywhere]">{{ $ticket->asunto }}</h2>
                    <span class="text-[12.5px] text-gris">{{ $linea }}</span>
                </div>

                <div class="flex flex-wrap gap-[9px] w-full lg:w-auto">
                    <select wire:key="estado-{{ $ticket->estado->value }}" wire:change="cambiarEstado($event.target.value)"
                            aria-label="Cambiar estado del ticket" @disabled(! $puedeAtender) class="{{ $selectCabecera }}">
                        @foreach ($estados as $opcion)
                            <option value="{{ $opcion->value }}" @selected($opcion === $ticket->estado)>{{ $opcion->etiqueta() }}</option>
                        @endforeach
                    </select>
                    <select wire:key="asignado-{{ $ticket->asignadoA?->uuid }}" wire:change="asignar($event.target.value)"
                            aria-label="Asignar el ticket" @disabled(! $puedeAtender) class="{{ $selectCabecera }}">
                        @foreach ($opcionesDeAsignacion as $valor => $nombre)
                            <option value="{{ $valor }}" @selected($valor === (string) $ticket->asignadoA?->uuid)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        @if ($aviso)
            <x-alerta tipo="error">{{ $aviso }}</x-alerta>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-3 items-start">
            <div class="min-w-0 flex flex-col gap-3">
                <x-admin-soporte.tarjeta-ficha gap="gap-[14px]">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="m-0 text-[14.5px] font-semibold">Conversación</h3>
                        <span class="text-[12px] text-gris">{{ $conteo }}</span>
                    </div>
                    <div class="flex flex-col gap-[11px]">
                        @foreach ($mensajes as $mensaje)
                            <x-admin-soporte.mensaje :mensaje="$mensaje" />
                        @endforeach
                    </div>
                </x-admin-soporte.tarjeta-ficha>

                @if ($puedeAtender)
                    <x-admin-soporte.tarjeta-ficha gap="gap-[11px]" x-data="{ borrador: $wire.$entangle('borrador') }">
                        <div class="flex flex-wrap items-center justify-between gap-[9px]">
                            <h3 class="m-0 text-[14.5px] font-semibold">Responder al taller</h3>
                            <div class="flex flex-wrap gap-[7px]">
                                @foreach ($respuestasRapidas as $frase)
                                    <button type="button" data-texto="{{ $frase['texto'] }}"
                                            x-on:click="borrador = (borrador ? borrador.replace(/\s*$/, ' ') : '') + $el.dataset.texto; $refs.respuesta.focus()"
                                            class="min-h-8 px-[10px] bg-superficie text-primario border border-borde rounded-full text-[11.5px] font-semibold hover:border-primario hover:bg-primario-suave">{{ $frase['etiqueta'] }}</button>
                                @endforeach
                            </div>
                        </div>

                        <div class="flex flex-col gap-[6px]">
                            <label for="soporte-respuesta" class="sr-only">Respuesta al taller</label>
                            <textarea id="soporte-respuesta" x-ref="respuesta" x-model="borrador" rows="4"
                                      placeholder="Escribí la respuesta que va a ver el taller en su hilo de soporte…"
                                      @error('respuesta') aria-invalid="true" aria-describedby="soporte-respuesta-error" @enderror
                                      class="w-full px-[13px] py-3 text-[14px] leading-[1.55] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none resize-y placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('respuesta') ? 'border-error' : 'border-borde' }}"></textarea>
                            @error('respuesta')
                                <x-admin.error-de-campo id="soporte-respuesta-error">{{ $message }}</x-admin.error-de-campo>
                            @enderror
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-[10px]">
                            <span x-cloak x-show="borrador.trim() !== ''" class="flex-1 min-w-[160px] text-[11.5px] leading-[1.45] text-gris text-pretty">Le va a llegar como respuesta en su hilo de soporte y por correo.</span>
                            <span x-cloak x-show="borrador.trim() === ''" class="flex-1 min-w-[160px] text-[11.5px] leading-[1.45] text-gris text-pretty">Escribí algo para poder enviar. Al responder, el ticket pasa a En progreso y queda a tu nombre.</span>

                            <div class="flex flex-wrap gap-[9px] w-full lg:w-auto">
                                <button type="button" wire:click="responder(true)" wire:loading.attr="disabled" wire:target="responder"
                                        x-bind:disabled="borrador.trim() === ''" @disabled(blank($borrador))
                                        class="flex-[1_1_100%] lg:flex-none min-h-11 px-[15px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold enabled:hover:border-primario disabled:text-gris-suave">Responder y resolver</button>
                                <button type="button" wire:click="responder(false)" wire:loading.attr="disabled" wire:target="responder"
                                        x-bind:disabled="borrador.trim() === ''" @disabled(blank($borrador))
                                        class="flex-[1_1_100%] lg:flex-none min-h-11 px-[17px] bg-primario text-white border-0 rounded-[9px] text-[13.5px] font-semibold enabled:hover:brightness-[1.08] disabled:bg-primario-borde">Enviar respuesta</button>
                            </div>
                        </div>
                    </x-admin-soporte.tarjeta-ficha>
                @else
                    <x-admin-soporte.tarjeta-ficha gap="gap-1">
                        <h3 class="m-0 text-[14.5px] font-semibold">Solo lectura</h3>
                        <p class="m-0 text-[12.5px] leading-[1.45] text-gris text-pretty">Tu rol puede ver este ticket, pero responderlo, cambiarle el estado o asignarlo es de quien atiende soporte.</p>
                    </x-admin-soporte.tarjeta-ficha>
                @endif
            </div>

            <div class="min-w-0 flex flex-col gap-3">
                <x-admin-soporte.tarjeta-ficha>
                    <div class="flex items-center gap-[11px]">
                        <span class="size-9 flex-none rounded-[10px] bg-primario-suave flex items-center justify-center text-[12px] font-semibold text-primario" aria-hidden="true">{{ $taller['iniciales'] }}</span>
                        <div class="flex-1 min-w-0 flex flex-col gap-px">
                            <span class="text-[14px] font-semibold text-tinta truncate">{{ $taller['nombre'] }}</span>
                            @if ($taller['ubicacion'])
                                <span class="text-[11.5px] text-gris">{{ $taller['ubicacion'] }}</span>
                            @endif
                        </div>
                    </div>

                    @foreach ($taller['datos'] as $dato)
                        <x-admin-soporte.dato :etiqueta="$dato['etiqueta']" :valor="$dato['valor']" :aviso="$dato['aviso']" />
                    @endforeach
                    <x-admin-soporte.dato etiqueta="Quien escribe" :valor="$autor" />

                    <div class="flex flex-col gap-2 pt-[11px] border-t border-borde-suave">
                        @if ($urlDelTaller)
                            <a href="{{ $urlDelTaller }}" wire:navigate
                               class="flex items-center justify-center min-h-[43px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] no-underline text-[12.5px] font-semibold hover:border-primario">Ver el taller en el panel</a>
                        @endif
                        {{-- Lleva a la ficha del taller con el modal de «Entrar como» abierto (?entrar=1). --}}
                        @if ($puedeEntrarComo && $urlDelTaller)
                            <a href="{{ $urlDelTaller }}?entrar=1" wire:navigate
                               class="flex items-center justify-center gap-2 min-h-10 bg-primario-noche text-white border-0 rounded-[9px] no-underline text-[12.5px] font-semibold hover:text-white hover:brightness-[1.25]">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6"></path><circle cx="12" cy="12" r="2.6"></circle></svg>
                                Entrar como este taller
                            </a>
                        @endif
                    </div>
                </x-admin-soporte.tarjeta-ficha>

                <x-admin-soporte.tarjeta-ficha gap="gap-[10px]">
                    <h3 class="m-0 text-[14.5px] font-semibold">Datos del ticket</h3>
                    <x-admin-soporte.dato etiqueta="Ticket" :valor="$ticket->numeroVisible()" />
                    <x-admin-soporte.dato etiqueta="Abierto" :valor="$abierto" />
                    <x-admin-soporte.dato etiqueta="Canal" :valor="$ticket->canal->etiqueta()" />
                    <x-admin-soporte.dato etiqueta="Prioridad" :valor="$ticket->prioridad->etiqueta()" />
                    <x-admin-soporte.dato etiqueta="Asignado a" :valor="$ticket->asignadoA?->nombre ?? 'Sin asignar'" />
                </x-admin-soporte.tarjeta-ficha>

                @if ($otros !== [])
                    <x-admin-soporte.tarjeta-ficha gap="gap-[10px]">
                        <h3 class="m-0 text-[14.5px] font-semibold">Otros tickets de este taller</h3>
                        @foreach ($otros as $otro)
                            <a href="{{ route('admin.soporte.ticket', $otro) }}" wire:navigate wire:key="otro-{{ $otro->uuid }}"
                               class="flex items-center gap-[9px] px-[10px] py-[9px] rounded-[10px] bg-superficie-clara border border-borde-suave no-underline hover:border-primario">
                                <span class="flex-none text-[11px] font-semibold text-primario tabular-nums">{{ $otro->numeroVisible() }}</span>
                                <span class="flex-1 min-w-0 text-[12px] text-tinta truncate">{{ $otro->asunto }}</span>
                                <x-admin-soporte.estado :estado="$otro->estado" variante="mini" class="flex-none" />
                            </a>
                        @endforeach
                    </x-admin-soporte.tarjeta-ficha>
                @endif
            </div>
        </div>
    </div>
</x-admin-soporte.pagina>
