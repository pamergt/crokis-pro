{{--
    Ficha de un taller. `$ficha` viene de TalleresDetalle::render() (ver
    DetalleDelTaller). Los botones de gestión solo los ve quien puede usarlos;
    el servidor valida el permiso de cada acción de todos modos.
--}}
@php
    $tonos = [
        'peligro' => ['bg-coral-suave border-coral-borde text-coral-fuerte', 'alerta'],
        'aviso' => ['bg-ambar-suave border-ambar-borde text-ambar-fuerte', 'alerta'],
        'exito' => ['bg-exito-suave border-exito-borde text-exito', 'check'],
    ];
    $boton = 'flex items-center justify-center gap-2 flex-[1_1_100%] lg:flex-none min-h-[42px] px-[15px] rounded-[9px] text-[13px] font-semibold';
@endphp

<div class="min-h-full px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]">
    <div class="w-full max-w-[1240px] mx-auto flex flex-col gap-[14px]">

        <div class="flex flex-col gap-3 pb-[14px] border-b border-borde">
            <x-admin-talleres.volver />

            <div class="flex flex-wrap items-start justify-between gap-[14px]">
                <div class="min-w-0 flex items-center gap-3">
                    <x-admin-talleres.avatar :estado="$ficha->estado" :iniciales="$ficha->iniciales" class="size-12 rounded-[12px] text-[16px]" />
                    <div class="min-w-0 flex flex-col gap-[3px]">
                        <div class="flex flex-wrap items-center gap-[9px]">
                            <h2 class="m-0 text-[19px] lg:text-[22px] font-semibold tracking-[-.01em] [overflow-wrap:anywhere]">{{ $ficha->nombre }}</h2>
                            <x-admin-talleres.pildora :estado="$ficha->estado" punto class="px-[10px] py-1 text-[11.5px]" />
                        </div>
                        <span class="text-[12.5px] text-gris">{{ $ficha->linea() }}</span>
                    </div>
                </div>

                <div class="flex flex-wrap gap-[9px] w-full lg:w-auto">
                    @if ($puedeEntrar)
                        <button type="button" wire:click="abrirEntrada"
                                class="{{ $boton }} bg-primario-noche text-white border-0 hover:brightness-125">
                            <x-icono nombre="ojo" tamano="15" trazo="2" />
                            Entrar como este taller
                        </button>
                    @endif
                    @if ($puedeGestionar)
                        @if ($ficha->duenoPendiente)
                            <button type="button" wire:click="reenviarEnlace" wire:loading.attr="disabled" wire:target="reenviarEnlace"
                                    class="{{ $boton }} bg-white text-primario border-[1.5px] border-borde hover:border-primario disabled:opacity-60">{{ $reenviado ? 'Enlace reenviado' : 'Reenviar enlace de activación' }}</button>
                        @endif
                        @if ($suspendido)
                            <button type="button" wire:click="reactivar" wire:loading.attr="disabled" wire:target="reactivar"
                                    class="{{ $boton }} bg-white text-exito border-[1.5px] border-exito-borde hover:border-exito disabled:opacity-60">Reactivar taller</button>
                        @else
                            <button type="button" wire:click="abrirSuspension"
                                    class="{{ $boton }} bg-white text-coral-fuerte border-[1.5px] border-coral-borde hover:border-coral-fuerte">Suspender taller</button>
                        @endif
                    @endif
                </div>
            </div>

            @if ($alerta)
                <div role="status" class="flex items-center gap-[10px] px-[13px] py-[11px] rounded-[11px] border {{ $tonos[$alerta['tono']][0] }}">
                    <x-icono :nombre="$tonos[$alerta['tono']][1]" tamano="16" trazo="2" />
                    <span class="flex-1 min-w-0 text-[12.5px] leading-[1.45] font-medium text-pretty">{{ $alerta['texto'] }}</span>
                </div>
            @endif
        </div>

        <div class="grid gap-3 items-start grid-cols-1 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
            <div class="min-w-0 flex flex-col gap-3">
                <x-admin-talleres.tarjeta class="border-borde bg-white">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="m-0 text-[14.5px] font-semibold">Usuarios del taller</h3>
                        <span class="text-[12px] text-gris">{{ \App\Services\Plataforma\Talleres\FormatoDeTaller::contar(count($ficha->equipo), 'usuario', 'usuarios') }}</span>
                    </div>
                    <div class="flex flex-col">
                        @forelse ($ficha->equipo as $miembro)
                            @php
                                $desactivado = $miembro->estado === \App\Enums\EstadoMembresia::Desactivado;
                            @endphp
                            <div class="flex flex-wrap items-center gap-[10px] py-[10px] {{ $loop->last ? '' : 'border-b border-borde-suave' }}">
                                <span class="size-[30px] flex-none rounded-lg flex items-center justify-center text-[11px] font-semibold {{ $desactivado ? 'bg-superficie text-gris' : 'bg-primario-suave text-primario' }}">{{ $miembro->iniciales }}</span>
                                <div class="flex-1 min-w-[130px] flex flex-col gap-px">
                                    <span class="text-[13px] font-semibold text-tinta">{{ $miembro->nombre }}</span>
                                    <span class="text-[11.5px] text-gris [overflow-wrap:anywhere]">{{ $miembro->correo }}</span>
                                </div>
                                <span class="flex-none text-[12px] text-tinta-suave whitespace-nowrap">{{ $miembro->rol }}</span>
                                <x-admin-talleres.pildora :estado="$miembro->estado" class="flex-none px-[9px] py-[3px] text-[11px]">{{ $miembro->estado === \App\Enums\EstadoMembresia::Pendiente ? 'Pendiente' : $miembro->estado->etiqueta() }}</x-admin-talleres.pildora>
                            </div>
                        @empty
                            <span class="py-[10px] text-[12.5px] text-gris">Este taller todavía no tiene usuarios.</span>
                        @endforelse
                    </div>
                </x-admin-talleres.tarjeta>

                <x-admin-talleres.tarjeta titulo="Actividad reciente" class="border-borde bg-white">
                    <div class="flex flex-col">
                        @forelse ($ficha->actividad as $evento)
                            @php
                                [$fondo, $icono] = match ($evento->tipo) {
                                    'pedido' => ['bg-primario-suave text-primario', 'pedido'],
                                    'ticket' => ['bg-ambar-suave text-ambar-fuerte', 'ticket'],
                                    'usuarios' => ['bg-primario-suave text-primario', 'internos'],
                                    'sobre' => ['bg-ambar-suave text-ambar-fuerte', 'sobre'],
                                    'talleres' => ['bg-primario-suave text-primario', 'talleres'],
                                    'plan' => ['bg-primario-suave text-primario', 'planes'],
                                    'alerta' => ['bg-coral-suave text-coral-fuerte', 'alerta'],
                                    'pausa' => ['bg-coral-suave text-coral-fuerte', 'pausa'],
                                    'ojo' => ['bg-superficie text-tinta-suave', 'ojo'],
                                    default => ['bg-exito-suave text-exito', 'check'],
                                };
                            @endphp
                            <div class="flex gap-[10px] py-[9px] {{ $loop->last ? '' : 'border-b border-borde-suave' }}">
                                <span class="size-[26px] flex-none rounded-[7px] flex items-center justify-center {{ $fondo }}">
                                    <x-icono :nombre="$icono" tamano="13" trazo="2" />
                                </span>
                                <div class="flex-1 min-w-0 flex flex-col gap-px">
                                    <span class="text-[12.5px] leading-[1.45] text-tinta text-pretty">{{ $evento->texto }}</span>
                                    <span class="text-[11px] text-gris">{{ $evento->meta }}</span>
                                </div>
                            </div>
                        @empty
                            <span class="py-[9px] text-[12.5px] text-gris">Todavía no hay actividad registrada.</span>
                        @endforelse
                    </div>
                </x-admin-talleres.tarjeta>
            </div>

            <div class="min-w-0 flex flex-col gap-3">
                <x-admin-talleres.tarjeta titulo="Datos del taller" separacion="gap-[11px]" class="border-borde bg-white">
                    @foreach ([
                        'Nombre' => $ficha->nombre,
                        'Ubicación' => $ficha->ubicacion,
                        'NIT' => $ficha->nit,
                        'Administrador' => $ficha->dueno ?? 'Sin definir',
                        'Correo del admin' => $ficha->correoDelDueno ?? 'Sin definir',
                        'Fecha de alta' => $ficha->alta,
                        'Última actividad' => $ficha->ultimaActividad,
                    ] as $etiqueta => $valor)
                        <div class="flex flex-wrap items-baseline justify-between gap-[10px]">
                            <span class="text-[12px] text-gris">{{ $etiqueta }}</span>
                            <span class="text-[12.5px] font-semibold text-tinta text-right [overflow-wrap:anywhere]">{{ $valor }}</span>
                        </div>
                    @endforeach
                </x-admin-talleres.tarjeta>

                <x-admin-talleres.tarjeta separacion="gap-[11px]" class="{{ $ficha->plan?->enPrueba ? 'border-ambar-borde bg-[#FFFDF8]' : 'border-primario-linea bg-white' }}">
                    <div class="flex flex-wrap items-start justify-between gap-[10px]">
                        <div class="flex flex-col gap-0.5 min-w-0">
                            <span class="text-[12px] text-gris">Plan actual</span>
                            <span class="text-[15px] font-semibold text-tinta">{{ $ficha->plan?->nombre ?? 'Sin plan' }}</span>
                        </div>
                        @if ($ficha->plan)
                            <span class="flex-none text-[15px] font-bold text-tinta tabular-nums">{{ $ficha->plan->precio }}</span>
                        @endif
                    </div>
                    <span class="text-[12px] leading-[1.45] text-tinta-suave text-pretty">{{ $ficha->plan?->nota ?? 'Este taller no tiene una suscripción vigente.' }}</span>
                    @if ($puedeGestionar)
                        <button type="button" wire:click="abrirCambioDePlan"
                                class="min-h-10 bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold hover:border-primario">Cambiar plan</button>
                    @endif
                </x-admin-talleres.tarjeta>

                <x-admin-talleres.tarjeta titulo="Uso del sistema" separacion="gap-[9px]" class="border-borde bg-white">
                    @foreach ($ficha->uso as $uso)
                        <div class="flex items-baseline justify-between gap-[10px]">
                            <span class="text-[12px] text-gris">{{ $uso['etiqueta'] }}</span>
                            <span class="text-[12.5px] font-semibold text-tinta tabular-nums">{{ $uso['valor'] }}</span>
                        </div>
                    @endforeach
                </x-admin-talleres.tarjeta>
            </div>
        </div>
    </div>

    @if ($modal === $this::MODAL_SUSPENDER)
        @include('livewire.admin.talleres-detalle.suspender')
    @elseif ($modal === $this::MODAL_PLAN && $planes)
        @include('livewire.admin.talleres-detalle.plan')
    @elseif ($modal === $this::MODAL_ENTRAR && $quienEntra)
        @include('livewire.admin.talleres-detalle.entrar')
    @endif
</div>
