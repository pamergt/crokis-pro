{{--
    Pedidos → Detalle. Todo llega calculado en $datos (DetalleDelPedido) y $acciones.
    Los colores de estado salen de datos (enums) y por eso van en `style` dentro de <x-pildora>.
--}}
@use('App\Enums\EstadoPedido')

@php
    $colores = $pedido->estado->colores();
    $mockup = $datos['mockup'];
    $botonPrimario = 'min-h-11 flex-[1_1_100%] lg:flex-[0_0_auto] px-[18px] flex items-center justify-center bg-primario text-white hover:text-white rounded-[10px] text-[14px] font-semibold no-underline hover:brightness-[1.08]';
    $botonSecundario = 'min-h-11 flex-[1_1_100%] lg:flex-[0_0_auto] px-[18px] flex items-center justify-center bg-white text-primario hover:text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold no-underline hover:border-primario hover:bg-superficie';
@endphp

<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
    <div class="w-full max-w-[1180px] mx-auto flex flex-col gap-4">

        @if ($aviso)
            <x-alerta tipo="exito">{{ $aviso }}</x-alerta>
        @endif
        @if ($errors->any())
            <x-alerta tipo="error">{{ $errors->first() }}</x-alerta>
        @endif

        {{-- Encabezado y acciones --}}
        <div class="flex flex-wrap items-start justify-between gap-[14px] pb-4 border-b border-borde">
            <div class="flex flex-col gap-2 min-w-0">
                <a href="{{ route('taller.pedidos') }}" class="flex items-center gap-[7px] self-start text-[13px] font-medium text-primario no-underline">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    Volver a pedidos
                </a>
                <div class="flex flex-wrap items-center gap-[10px]">
                    <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em]">{{ $pedido->etiquetaNumero() }} · {{ $pedido->cliente->nombre }}</h2>
                    <x-pildora :bg="$colores['bg']" :fg="$colores['fg']" class="px-[11px]!">{{ $pedido->etiquetaDeEstado() }}</x-pildora>
                </div>
                <span class="text-[13px] text-gris">Creado el {{ $creado }}@if ($pedido->estado !== EstadoPedido::Borrador && $pedido->estado !== EstadoPedido::Rechazado) · {{ $fechaLinea }}@endif</span>
            </div>

            @if ($acciones !== [])
                <div class="flex flex-wrap gap-[10px] w-full lg:w-auto">
                    @foreach ($acciones as $accion)
                        @php($clases = $accion['tipo'] === 'primario' ? $botonPrimario : $botonSecundario)
                        @if (isset($accion['accion']['envio']))
                            <button type="button" class="{{ $clases }}" x-on:click="$dispatch('abrir-envio', { pedido: @js($accion['accion']['envio']) })">{{ $accion['etiqueta'] }}</button>
                        @else
                            <button type="button" class="{{ $clases }}" wire:loading.attr="disabled"
                                    @isset($accion['confirmar']) wire:confirm="{{ $accion['confirmar'] }}" @endisset
                                    @isset($accion['accion']['estado']) wire:click="cambiarEstado('{{ $accion['accion']['estado'] }}')"
                                    @else wire:click="{{ $accion['accion']['metodo'] }}" @endisset>{{ $accion['etiqueta'] }}</button>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] gap-4 items-start">
            <div class="min-w-0 flex flex-col gap-4">

                {{-- Especificación y arte --}}
                <section class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
                    <h2 class="m-0 text-[15px] font-semibold">Especificación</h2>
                    @foreach ($datos['especificaciones'] as $especificacion)
                        <div class="grid grid-cols-[repeat(2,minmax(0,1fr))] lg:grid-cols-[repeat(3,minmax(0,1fr))] gap-[14px]">
                            @foreach ($especificacion as $fila)
                                <div class="flex flex-col gap-[3px]">
                                    <span class="text-[12px] font-medium text-gris">{{ $fila['etiqueta'] }}</span>
                                    <span class="text-[14px] font-medium text-tinta text-pretty">{{ $fila['valor'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach

                    @foreach ($datos['arte'] as $archivo)
                        <div wire:key="arte-{{ $archivo['uuid'] }}" class="flex items-center gap-3 px-[14px] py-[13px] rounded-xl bg-superficie border border-borde">
                            <span class="size-9 flex-none rounded-[9px] bg-white border border-borde flex items-center justify-center">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"></path><path d="M14 3v5h5"></path></svg>
                            </span>
                            <div class="flex-1 min-w-0 flex flex-col gap-0.5">
                                <span class="text-[13.5px] font-medium text-tinta [overflow-wrap:anywhere]">{{ $archivo['nombre'] }}</span>
                                <span class="text-[12px] text-gris">{{ $archivo['detalle'] }}</span>
                            </div>
                            @if ($puedeGestionar)
                                <button type="button" wire:click="quitarArte('{{ $archivo['uuid'] }}')" wire:confirm="¿Quitar «{{ $archivo['nombre'] }}» del pedido?"
                                        class="text-[13px] font-medium text-gris hover:text-error whitespace-nowrap">Quitar</button>
                            @endif
                            <a href="{{ route('taller.pedidos.arte', [$pedido->uuid, $archivo['uuid']]) }}" class="text-[13px] font-medium no-underline whitespace-nowrap">Descargar</a>
                        </div>
                    @endforeach

                    @if ($datos['arte'] === [])
                        <div class="flex items-center gap-3 px-[14px] py-[13px] rounded-xl bg-superficie border border-borde">
                            <span class="text-[13px] text-gris">Todavía no hay arte para este pedido.</span>
                        </div>
                    @endif

                    @if ($puedeGestionar && $abierto)
                        <label class="self-start text-[13px] font-medium text-primario hover:text-primario-fuerte cursor-pointer has-[:focus-visible]:underline">
                            <span wire:loading.remove wire:target="arteNuevo">{{ $datos['arte'] === [] ? 'Subir arte' : 'Subir otro archivo' }}</span>
                            <span wire:loading wire:target="arteNuevo">Subiendo…</span>
                            <input type="file" multiple wire:model="arteNuevo" class="sr-only" accept=".ai,.eps,.svg,.pdf,.png,.jpg,.jpeg,.cdr">
                        </label>
                    @endif
                </section>

                {{-- Mockup --}}
                <section class="flex flex-col gap-[14px] p-[18px] border border-borde rounded-2xl">
                    <div class="flex flex-wrap items-center justify-between gap-[10px]">
                        <h2 class="m-0 text-[15px] font-semibold">Mockup para aprobación</h2>
                        <x-pildora :bg="$mockup['bg']" :fg="$mockup['fg']" class="text-[11.5px]!">{{ $mockup['etiqueta'] }}</x-pildora>
                    </div>
                    <div class="flex flex-col lg:flex-row gap-[14px]">
                        <div class="flex-none w-full lg:w-[212px] h-[172px] rounded-xl border border-borde bg-superficie relative overflow-hidden flex items-center justify-center">
                            @if ($mockup['tieneImagen'])
                                <img src="{{ route('taller.pedidos.mockup', [$pedido->uuid, $mockup['version']]) }}" alt="Mockup, versión {{ $mockup['version'] }}" class="absolute inset-0 size-full object-contain bg-white">
                            @else
                                <div class="absolute inset-0 bg-[repeating-linear-gradient(45deg,color-mix(in_srgb,var(--color-primario)_6%,transparent)_0_8px,transparent_8px_16px)]"></div>
                                <div class="relative flex flex-col items-center gap-2">
                                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#8FA3A6" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"></rect><circle cx="9" cy="10" r="1.6"></circle><path d="m5 17 5-5 4 4 2-2 3 3"></path></svg>
                                    <span class="text-[12px] text-gris">Vista del mockup</span>
                                </div>
                            @endif
                        </div>
                        <div class="flex-1 min-w-0 flex flex-col gap-[10px]">
                            <p class="m-0 text-[13.5px] leading-[1.6] text-tinta-suave text-pretty">{{ $mockup['nota'] }}</p>
                            @if ($puedeGestionar && $abierto)
                                <div class="flex flex-wrap gap-[10px]">
                                    @if ($mockup['version'] !== null)
                                        <button type="button" wire:click="enviarMockup" wire:loading.attr="disabled"
                                                class="min-h-[42px] px-4 bg-primario text-white rounded-[9px] text-[13.5px] font-semibold hover:brightness-[1.08]">Enviar al cliente</button>
                                        @if ($mockup['esperando'])
                                            <button type="button" wire:click="aprobarMockup" wire:loading.attr="disabled"
                                                    class="min-h-[42px] px-4 bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold hover:border-primario">Marcar como aprobado</button>
                                        @endif
                                    @endif
                                    <label class="min-h-[42px] px-4 flex items-center bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold cursor-pointer hover:border-primario has-[:focus-visible]:border-primario">
                                        <span wire:loading.remove wire:target="mockupNuevo">{{ $mockup['version'] === null ? 'Subir mockup' : 'Subir nueva versión' }}</span>
                                        <span wire:loading wire:target="mockupNuevo">Subiendo…</span>
                                        <input type="file" wire:model="mockupNuevo" class="sr-only" accept=".png,.jpg,.jpeg,.webp">
                                    </label>
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

                {{-- Línea de tiempo --}}
                <section class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
                    <h2 class="m-0 text-[15px] font-semibold">Línea de tiempo</h2>
                    <ol class="m-0 p-0 list-none flex flex-col">
                        @foreach ($datos['historial'] as $paso)
                            @php($ultimo = $loop->last)
                            <li class="flex gap-[13px]">
                                <div class="flex-none flex flex-col items-center w-[22px]">
                                    <span class="size-5 box-border rounded-full border-2 {{ match ($paso['estado']) { 'actual' => 'bg-primario border-primario', 'hecho' => 'bg-exito border-exito', default => 'bg-white border-primario-borde' } }}"></span>
                                    <span class="flex-1 w-0.5 {{ $ultimo ? 'bg-transparent' : ($paso['estado'] === 'pendiente' ? 'bg-borde min-h-[22px]' : 'bg-exito-borde min-h-[22px]') }}"></span>
                                </div>
                                <div class="flex-1 min-w-0 flex flex-col gap-0.5 pb-4">
                                    <span class="text-[13.5px] {{ $paso['estado'] === 'actual' ? 'font-semibold' : 'font-medium' }} {{ $paso['estado'] === 'pendiente' ? 'text-gris' : 'text-tinta' }}">{{ $paso['etiqueta'] }}</span>
                                    <span class="text-[12.5px] text-gris">{{ $paso['meta'] }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            </div>

            <div class="min-w-0 flex flex-col gap-4">

                {{-- Cliente --}}
                @if ($datos['cliente'])
                    <section class="flex flex-col gap-3 p-[18px] border border-borde rounded-2xl">
                        <h2 class="m-0 text-[15px] font-semibold">Cliente</h2>
                        <div class="flex items-center gap-3">
                            <span class="size-[42px] flex-none rounded-[11px] bg-primario-suave flex items-center justify-center text-[14px] font-semibold text-primario">{{ $datos['cliente']['iniciales'] }}</span>
                            <div class="flex flex-col gap-0.5 min-w-0">
                                <span class="text-[14.5px] font-semibold text-tinta">{{ $datos['cliente']['nombre'] }}</span>
                                <span class="text-[12.5px] text-gris">{{ $datos['cliente']['contacto'] }}</span>
                            </div>
                        </div>
                        <div class="flex flex-col gap-2">
                            @foreach ($datos['cliente']['datos'] as $dato)
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-[12.5px] text-gris">{{ $dato['etiqueta'] }}</span>
                                    <span class="text-[13px] font-medium text-tinta text-right">{{ $dato['valor'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Asignación --}}
                <section class="flex flex-col gap-[13px] p-[18px] border border-borde rounded-2xl">
                    <h2 class="m-0 text-[15px] font-semibold">Asignación</h2>
                    <div class="flex flex-col gap-[10px]">
                        @foreach ($datos['asignacion'] as $fila)
                            <div class="flex items-center gap-[11px] px-[13px] py-3 rounded-[11px] bg-superficie border border-borde">
                                <span class="size-8 flex-none rounded-[9px] bg-white flex items-center justify-center text-primario">
                                    <x-icono :nombre="$fila['icono']" tamano="16" trazo="1.9" />
                                </span>
                                <div class="flex-1 min-w-0 flex flex-col gap-0.5">
                                    <span class="text-[12px] text-gris">{{ $fila['etiqueta'] }}</span>
                                    <span class="text-[13.5px] font-medium text-tinta">{{ $fila['valor'] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @if ($urlProduccion)
                        <a href="{{ $urlProduccion }}" class="text-[13px] font-medium no-underline">Cambiar asignación</a>
                    @endif
                </section>

                {{-- Costos: solo con pedidos.ver_precios --}}
                @if ($datos['costos'])
                    <section class="flex flex-col gap-[13px] p-[18px] border border-borde rounded-2xl">
                        <h2 class="m-0 text-[15px] font-semibold">Costos</h2>
                        <div class="flex flex-col gap-[9px]">
                            @foreach ($datos['costos'] as $costo)
                                <div class="flex items-center justify-between gap-3 {{ $costo['total'] ? 'pt-[10px] border-t border-borde' : '' }}">
                                    <span class="{{ $costo['total'] ? 'text-[14px] font-semibold text-tinta' : 'text-[13px] font-normal text-gris' }}">{{ $costo['etiqueta'] }}</span>
                                    <span class="tabular-nums {{ $costo['total'] ? 'text-[14px] font-bold '.(str_starts_with($costo['valor'], '−') ? 'text-error' : 'text-exito') : 'text-[13px] font-medium text-tinta' }}">{{ $costo['valor'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        </div>
    </div>

    {{-- El panel del envío de Entregas (se abre con «abrir-envio»): una sola vez, sin `relative` ni `overflow` alrededor. --}}
    @if (collect($acciones)->contains(fn ($accion) => isset($accion['accion']['envio'])))
        <livewire:taller.pedidos.entregas-envio />
    @endif
</div>
