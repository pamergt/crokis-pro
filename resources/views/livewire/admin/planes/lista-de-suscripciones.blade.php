{{--
    Planes → pestaña Suscripciones: cifras de cobro, filtros y la tabla de la
    suscripción de cada taller. El buscador vive en la topbar del shell y avisa
    con `shell-buscar`.
--}}
@php($columnas = $puedeGestionar
    ? 'grid-cols-[minmax(150px,1.4fr)_minmax(104px,1fr)_124px_108px_40px]'
    : 'grid-cols-[minmax(150px,1.4fr)_minmax(104px,1fr)_124px_108px]')

<div class="flex-1 w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]"
     x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)">

    @if ($sinPlanes)
        <x-admin-planes.vacio>
            <a href="{{ route('admin.planes') }}" wire:navigate
               class="flex items-center min-h-[46px] px-5 bg-primario text-white hover:text-white border-0 rounded-[10px] text-[14.5px] font-semibold no-underline shadow-boton hover:brightness-[1.08]">Ir a Planes</a>
        </x-admin-planes.vacio>
    @else
        <x-admin-planes.barra pestana="suscripciones" :conteos="$conteos" />

        @if ($aviso && ! $ventana && ! $ventanaDeSolicitud)
            <x-alerta tipo="error">{{ $aviso }}</x-alerta>
        @endif

        @if ($confirmacion)
            <x-alerta tipo="exito">{{ $confirmacion }}</x-alerta>
        @endif

        <div class="flex flex-col gap-3">
            <div class="grid grid-cols-2 lg:grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-3">
                @foreach ($kpis as $kpi)
                    <div class="min-w-0 flex flex-col gap-[3px] px-[14px] py-[13px] border rounded-xl {{ $kpi['fondo'] }} {{ $kpi['borde'] }}">
                        <span class="text-[11.5px] text-tinta-suave">{{ $kpi['etiqueta'] }}</span>
                        <span class="text-[21px] font-bold tabular-nums leading-[1.1] whitespace-nowrap {{ $kpi['color'] }}">{{ $kpi['valor'] }}</span>
                        <span class="text-[11px] leading-[1.4] text-gris text-pretty">{{ $kpi['ayuda'] }}</span>
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @foreach ($chips as $chip)
                    <button type="button" wire:click="elegirEstado('{{ $chip['valor'] }}')" aria-pressed="{{ $chip['activo'] ? 'true' : 'false' }}"
                            class="flex items-center gap-[7px] min-h-[34px] px-[11px] border-[1.5px] rounded-full text-[12px] hover:border-primario {{ $chip['activo'] ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal' }}">
                        @if ($chip['punto'])
                            <span class="size-[6px] rounded-full" style="background: {{ $chip['punto'] }}"></span>
                        @endif
                        {{ $chip['etiqueta'] }}
                        <span class="text-[11px] tabular-nums {{ $chip['activo'] ? 'text-primario' : 'text-gris-suave' }}">{{ $chip['cantidad'] }}</span>
                    </button>
                @endforeach

                <select wire:model.live="plan" aria-label="Filtrar por plan"
                        class="h-[34px] box-border px-[10px] text-[12px] text-tinta bg-white border-[1.5px] border-borde rounded-lg outline-none lg:ml-auto focus:border-primario">
                    <option value="">Todos los planes</option>
                    @foreach ($planes as $opcion)
                        <option value="{{ $opcion->uuid }}">{{ $opcion->nombre }}</option>
                    @endforeach
                </select>
            </div>

            <div wire:loading.delay wire:target="busqueda, plan, elegirEstado" class="w-full">
                @include('livewire.admin.planes.esqueleto')
            </div>

            <div wire:loading.remove.delay wire:target="busqueda, plan, elegirEstado" class="border border-borde rounded-[14px] overflow-auto bg-white">
                <div aria-hidden="true" class="min-w-[580px] grid {{ $columnas }} gap-[10px] px-3 py-[10px] bg-superficie border-b border-borde text-[11px] font-semibold tracking-[.07em] uppercase text-gris">
                    <span>Taller</span>
                    <span>Plan</span>
                    <span class="text-center">Estado de pago</span>
                    <span class="text-right">Monto y próximo cobro</span>
                    @if ($puedeGestionar)
                        <span></span>
                    @endif
                </div>

                <div role="list" aria-label="Suscripciones">
                    @foreach ($filas as $fila)
                        <div role="listitem" class="min-w-[580px] grid {{ $columnas }} gap-[10px] items-center px-3 py-[11px] border-b border-borde-suave {{ $fila['pendiente'] ? 'bg-[#FFFAF8]' : 'bg-white' }}">
                            <span class="min-w-0 flex items-center gap-[9px]">
                                <span class="size-[30px] flex-none rounded-lg bg-superficie flex items-center justify-center text-[11px] font-semibold text-tinta-suave" aria-hidden="true">{{ $fila['iniciales'] }}</span>
                                <span class="min-w-0 flex flex-col gap-px">
                                    <span class="text-[13px] font-semibold text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila['taller'] }}</span>
                                    <span class="text-[11px] text-gris overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila['ubicacion'] }}</span>
                                </span>
                            </span>
                            <span class="min-w-0 flex flex-col gap-px">
                                <span class="text-[12.5px] text-tinta overflow-hidden text-ellipsis whitespace-nowrap">{{ $fila['plan'] }}</span>
                                <span class="text-[11px] {{ ($fila['solicitud'] ?? false) ? 'text-primario font-medium' : 'text-gris' }}">{{ $fila['ciclo'] }}</span>
                            </span>
                            <span class="flex justify-center">
                                <x-admin-planes.pildora :colores="$fila['estado']->colores()">{{ $fila['estado']->etiqueta() }}</x-admin-planes.pildora>
                            </span>
                            <span class="min-w-0 flex flex-col gap-px items-end">
                                <span class="text-[12.5px] font-semibold text-tinta tabular-nums">{{ $fila['monto'] }}</span>
                                <span class="text-[11px] tabular-nums overflow-hidden text-ellipsis whitespace-nowrap {{ $fila['pendiente'] ? 'text-coral-fuerte' : 'text-tinta-suave' }}">{{ $fila['cobro'] }}</span>
                            </span>
                            @if ($puedeGestionar)
                                <button type="button" wire:click="{{ ($fila['solicitud'] ?? false) ? 'gestionarSolicitud' : 'gestionar' }}('{{ $fila['uuid'] }}')"
                                        aria-label="{{ ($fila['solicitud'] ?? false) ? 'Revisar la solicitud de plan de' : 'Gestionar la suscripción de' }} {{ $fila['taller'] }}"
                                        class="size-[34px] flex items-center justify-center bg-white border-[1.5px] border-borde rounded-lg text-tinta-suave hover:border-primario">
                                    <x-icono nombre="puntos" tamano="16" trazo="2.4" />
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($filas === [])
                    <div class="flex flex-col items-center gap-[5px] px-5 py-[30px] text-center">
                        <span class="text-[13.5px] font-semibold text-tinta">Ninguna suscripción coincide</span>
                        <span class="text-[12px] text-gris">Probá con otro plan o estado de pago.</span>
                    </div>
                @endif
            </div>

            @if ($hayMas)
                <button type="button" wire:click="mostrarMas"
                        class="self-center min-h-[42px] px-5 bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold hover:border-primario">Mostrar más suscripciones</button>
            @endif

            @if ($nota)
                <x-admin-planes.aviso>{{ $nota }}</x-admin-planes.aviso>
            @endif
        </div>
    @endif

    @if ($ventana)
        @include('livewire.admin.planes.ventana-de-suscripcion')
    @endif

    @if ($ventanaDeSolicitud)
        @include('livewire.admin.planes.ventana-de-solicitud')
    @endif
</div>
