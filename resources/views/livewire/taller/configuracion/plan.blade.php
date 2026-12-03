{{--
    Configuración → Plan y facturación. Todo lo que se ve sale de la base. Cambiar
    de plan es una solicitud (el equipo de Crokis confirma el pago a mano) y
    «Cancelar suscripción» baja al plan Gratis; las tarjetas siguen deshabilitadas.
    «Descargar» abre la factura en una página para imprimir o guardar como PDF.
--}}
@php
    $ayudaDelPago = 'El pago se confirma con el equipo de Crokis después de tu solicitud';

    // Colores del diseño por tono: [texto, barra].
    $tonos = [
        'primario' => ['text-primario', 'bg-primario'],
        'ambar' => ['text-ambar-fuerte', 'bg-ambar-fuerte'],
        'coral' => ['text-coral-fuerte', 'bg-coral-fuerte'],
    ];

    $insignias = [
        'exito' => 'bg-exito-suave text-exito',
        'ambar' => 'bg-ambar-suave text-ambar-fuerte',
        'primario' => 'bg-primario-suave text-primario-fuerte',
        'neutro' => 'bg-superficie text-tinta-suave',
    ];

    // Distintivo de cada marca de tarjeta: [fondo, tamaño de letra, texto].
    $marcas = [
        'visa' => ['bg-[#1A1F71]', 'text-[10px]', 'VISA'],
        'mastercard' => ['bg-[#B8410F]', 'text-[7.5px]', 'MASTERCARD'],
        'amex' => ['bg-primario-fuerte', 'text-[10px]', 'AMEX'],
        'discover' => ['bg-[#8A4B00]', 'text-[8px]', 'DISCOVER'],
        'diners' => ['bg-tinta', 'text-[9px]', 'DINERS'],
    ];

    $estadosDeFactura = [
        'pagada' => 'bg-exito-suave text-exito',
        'pendiente' => 'bg-ambar-suave text-ambar-fuerte',
        'anulada' => 'bg-superficie text-gris',
    ];
@endphp

<div class="min-w-0 flex flex-col gap-4">

    @if ($confirmacion)
        <x-configuracion.aviso tipo="exito">{{ $confirmacion }}</x-configuracion.aviso>
    @endif

    @if ($aviso && ! $cambio)
        <x-configuracion.aviso tipo="error">{{ $aviso }}</x-configuracion.aviso>
    @endif

    <div class="flex items-start gap-[11px] px-[15px] py-[13px] rounded-xl bg-primario-suave border border-primario-linea">
        <svg class="flex-none mt-px" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
        <span class="text-[13px] leading-normal text-primario-fuerte text-pretty">Acá está lo que tu taller paga por usar Crokis Pro. El dinero que te pagan tus clientes por los pedidos se maneja en Finanzas.</span>
    </div>

    {{-- Solicitud de cambio de plan en revisión --}}
    @if ($solicitud)
        <section aria-labelledby="plan-solicitud-titulo" class="flex flex-wrap items-start gap-[11px] px-[15px] py-[13px] rounded-xl bg-ambar-suave border border-ambar-borde">
            <svg class="flex-none mt-px" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#A5690A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 7 12 12 15 14"></polyline></svg>
            <div class="flex-1 min-w-[220px] flex flex-col gap-[5px]">
                <h2 id="plan-solicitud-titulo" class="m-0 text-[14px] font-semibold text-ambar-fuerte">Solicitud en revisión</h2>
                <p class="m-0 text-[13px] leading-normal text-[#7A5410] text-pretty">
                    Pediste pasar a <strong class="font-semibold">{{ $solicitud['plan'] }}</strong>, ciclo {{ $solicitud['ciclo'] }}{{ $solicitud['cupon'] ? ', con el cupón '.$solicitud['cupon'] : '' }}.
                    Total a pagar: <strong class="font-semibold tabular-nums">{{ $solicitud['total'] }}</strong> (IVA incluido). La pediste el {{ $solicitud['fecha'] }}.
                </p>
                @inject('instruccionesDePago', 'App\Services\Plataforma\Planes\InstruccionesDePago')
                @if ($instrucciones = $instruccionesDePago->texto())
                    <p class="m-0 text-[13px] leading-normal text-[#7A5410] text-pretty">
                        Seguís con tu plan actual hasta que el equipo de Crokis confirme tu pago por transferencia o depósito. Para pagar, seguí estas instrucciones:
                    </p>
                    {{-- Texto plano que escribe Crokis: se escapa y respeta sus saltos de línea. --}}
                    <p class="m-0 mt-px px-3 py-[10px] rounded-[10px] bg-white border border-ambar-borde text-[13px] leading-[1.55] text-tinta [overflow-wrap:anywhere] whitespace-pre-line">{{ $instrucciones }}</p>
                @else
                    <p class="m-0 text-[13px] leading-normal text-[#7A5410] text-pretty">
                        Seguís con tu plan actual hasta que el equipo de Crokis confirme tu pago por transferencia o depósito. Si necesitás los datos para pagar, escribinos desde <a href="{{ route('taller.ayuda') }}" wire:navigate class="font-semibold text-ambar-fuerte underline">Ayuda</a>.
                    </p>
                @endif
            </div>
            @if ($puedeGestionar)
                <button type="button" wire:click="cancelarSolicitud" wire:loading.attr="disabled" wire:target="cancelarSolicitud"
                        wire:confirm="¿Cancelar tu solicitud de cambio de plan? Tu plan actual no cambia."
                        class="min-h-11 flex-[1_1_100%] lg:flex-none px-[16px] bg-white text-ambar-fuerte border-[1.5px] border-ambar-borde rounded-[10px] text-[13.5px] font-semibold hover:border-ambar-fuerte disabled:opacity-60">Cancelar solicitud</button>
            @endif
        </section>
    @endif

    {{-- Cobro pendiente (renovación o fin de la prueba): cómo pagar --}}
    @if ($cobroPendiente)
        @inject('instruccionesDelCobro', 'App\Services\Plataforma\Planes\InstruccionesDePago')
        <section aria-labelledby="plan-cobro-titulo" class="flex flex-col gap-[5px] px-[15px] py-[13px] rounded-xl bg-ambar-suave border border-ambar-borde">
            <h2 id="plan-cobro-titulo" class="m-0 text-[14px] font-semibold text-ambar-fuerte">Tenés un pago pendiente</h2>
            <p class="m-0 text-[13px] leading-normal text-[#7A5410] text-pretty">
                El comprobante de cobro de tu suscripción está en el historial de abajo. El equipo de Crokis confirma el pago por transferencia o depósito.
            </p>
            @if ($instrucciones = $instruccionesDelCobro->texto())
                {{-- Texto plano que escribe Crokis: se escapa y respeta sus saltos de línea. --}}
                <p class="m-0 mt-px px-3 py-[10px] rounded-[10px] bg-white border border-ambar-borde text-[13px] leading-[1.55] text-tinta [overflow-wrap:anywhere] whitespace-pre-line">{{ $instrucciones }}</p>
            @else
                <p class="m-0 text-[13px] leading-normal text-[#7A5410] text-pretty">
                    Si necesitás los datos para pagar, escribinos desde <a href="{{ route('taller.ayuda') }}" class="font-semibold text-ambar-fuerte underline">Ayuda</a>.
                </p>
            @endif
        </section>
    @endif

    {{-- Plan actual y uso --}}
    <section class="flex flex-col gap-4 p-[18px] border-[1.5px] rounded-2xl bg-white {{ $esGratis ? 'border-borde' : 'border-primario-linea' }}">
        @if ($plan)
            <div class="flex flex-wrap items-start justify-between gap-[14px]">
                <div class="min-w-0 flex flex-col gap-[5px]">
                    <div class="flex flex-wrap items-center gap-[9px]">
                        <h2 class="m-0 text-[19px] font-semibold tracking-[-.01em]">{{ $plan['nombre'] }}</h2>
                        <span class="px-[10px] py-1 rounded-full text-[11.5px] font-semibold {{ $insignias[$plan['tono']] }}">{{ $plan['estado'] }}</span>
                    </div>
                    <span class="text-[13px] leading-normal text-tinta-suave text-pretty">{{ $plan['detalle'] }}</span>
                </div>
                <div class="flex-none flex flex-col items-end gap-0.5">
                    <span class="text-[24px] font-bold text-tinta tabular-nums leading-[1.1]">{{ $plan['precio'] }}</span>
                    <span class="text-[12px] text-gris">{{ $plan['periodo'] }}</span>
                </div>
            </div>
        @else
            <span class="text-[13px] leading-normal text-tinta-suave text-pretty">Tu taller todavía no tiene un plan asignado. Escribinos y lo activamos.</span>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-[14px]">
            @foreach ($uso as $medida)
                @php
                    [$texto, $barra] = $tonos[$medida['tono']];
                @endphp
                <div class="min-w-0 flex flex-col gap-[6px]">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-0.5">
                        <span class="min-w-0 text-[12.5px] text-tinta-suave">{{ $medida['etiqueta'] }}</span>
                        <span class="min-w-0 text-[12.5px] font-semibold tabular-nums {{ $texto }}">{{ $medida['valor'] }}</span>
                    </div>
                    <span class="block h-[6px] rounded-full bg-[#E7EFEF] overflow-hidden" role="presentation">
                        <span class="block h-full rounded-full {{ $barra }}" style="width: {{ $medida['porcentaje'] }}%"></span>
                    </span>
                </div>
            @endforeach
        </div>

        @if ($plan)
            @php
                $bloqueo = match (true) {
                    (bool) $solicitud => 'Ya tenés una solicitud en revisión. Cancelala o esperá a que Crokis la confirme.',
                    ! $puedeGestionar => 'Solo quien administra la facturación puede cambiar el plan',
                    default => null,
                };
            @endphp

            <div class="flex flex-wrap gap-[10px]">
                <button type="button" wire:click="abrirCambio" @disabled($bloqueo !== null) @if ($bloqueo) title="{{ $bloqueo }}" @endif
                        class="min-h-11 flex-[1_1_100%] lg:flex-none px-[18px] bg-primario text-white rounded-[10px] text-[14px] font-semibold shadow-boton hover:brightness-[1.08] disabled:bg-primario-inactivo disabled:shadow-none disabled:hover:brightness-100 disabled:cursor-not-allowed">{{ $esGratis ? 'Ver planes de pago' : 'Cambiar de plan' }}</button>
                @if (! $esGratis && $plan['activo'])
                    <button type="button" wire:click="abrirCambio(true)" @disabled($bloqueo !== null) @if ($bloqueo) title="{{ $bloqueo }}" @endif
                            class="min-h-11 flex-[1_1_100%] lg:flex-none px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold hover:border-primario disabled:opacity-60 disabled:hover:border-borde disabled:cursor-not-allowed">Cancelar suscripción</button>
                @endif
            </div>
        @endif
    </section>

    {{-- Tarjetas guardadas --}}
    <x-configuracion.tarjeta separacion="gap-[14px]">
        <div class="flex flex-wrap items-center justify-between gap-[10px]">
            <h2 class="m-0 text-[15.5px] font-semibold">Método de pago</h2>
            <button type="button" disabled title="{{ $ayudaDelPago }}"
                    class="flex items-center gap-2 min-h-10 flex-none px-[14px] bg-white text-primario border-[1.5px] border-primario rounded-[9px] text-[13px] font-semibold">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Agregar tarjeta
            </button>
        </div>

        @foreach ($tarjetas as $tarjeta)
            @php
                [$fondo, $letra, $distintivo] = $marcas[$tarjeta->marca] ?? ['bg-gris', 'text-[10px]', mb_strtoupper($tarjeta->marca)];
                $nombreDeMarca = \App\Models\Plataforma\MetodoPago::MARCAS[$tarjeta->marca] ?? $tarjeta->marca;
                $fija = $tarjeta->principal || $tarjetas->count() <= 1;
            @endphp
            <div wire:key="tarjeta-{{ $tarjeta->id }}" class="flex flex-wrap items-center gap-[13px] p-[14px] rounded-xl border {{ $tarjeta->principal ? 'bg-superficie-clara border-primario-linea' : 'bg-white border-borde' }}">
                <span class="w-[46px] h-8 flex-none rounded-[7px] flex items-center justify-center font-bold tracking-[.03em] text-white {{ $fondo }} {{ $letra }}">{{ $distintivo }}</span>
                <div class="flex-1 min-w-[150px] flex flex-col gap-0.5">
                    <span class="text-[13.5px] font-semibold text-tinta tabular-nums">{{ $nombreDeMarca }} •••• {{ $tarjeta->ultimos4 }}</span>
                    <span class="text-[12px] text-gris">Vence {{ sprintf('%02d/%02d', $tarjeta->mes_vence, $tarjeta->anio_vence % 100) }} · {{ $tarjeta->nombre_titular }}</span>
                </div>
                @if ($tarjeta->principal)
                    <span class="flex-none px-[11px] py-[5px] rounded-full bg-primario-suave text-[11.5px] font-semibold text-primario-fuerte">Principal</span>
                @else
                    <button type="button" disabled title="{{ $ayudaDelPago }}"
                            class="flex-none min-h-[38px] px-[13px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold">Usar esta</button>
                @endif
                <button type="button" disabled aria-label="Quitar tarjeta"
                        title="{{ match (true) {
                            $tarjeta->principal => 'Es la tarjeta que cobra la suscripción. Marcá otra como principal para poder quitarla.',
                            $fija => 'Necesitás al menos una tarjeta guardada para cobrar la suscripción.',
                            default => $ayudaDelPago,
                        } }}"
                        class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] {{ $fija ? 'text-[#A9C4C8]' : 'text-gris' }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7h14"></path><path d="M9 7V4h6v3M7 7l1 13h8l1-13M10 11v6M14 11v6"></path></svg>
                </button>
            </div>
        @endforeach

        @if ($tarjetas->count() === 1)
            <span class="text-[12px] leading-[1.45] text-gris text-pretty">No podés quitar tu única tarjeta: la suscripción necesita una con qué cobrarse. Agregá otra primero.</span>
        @elseif ($tarjetas->count() > 1)
            <span class="text-[12px] leading-[1.45] text-gris text-pretty">La tarjeta principal no se puede quitar. Marcá otra como principal y después quitala.</span>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl border-[1.5px] border-dashed border-primario-borde bg-superficie-clara">
                <span class="flex-1 min-w-[170px] text-[13px] leading-normal text-tinta-suave text-pretty">Todavía no hay tarjeta guardada. El pago de tu plan se confirma con el equipo de Crokis después de tu solicitud.</span>
                <button type="button" disabled title="{{ $ayudaDelPago }}"
                        class="flex-none min-h-[42px] px-4 bg-white text-primario border-[1.5px] border-primario rounded-[9px] text-[13.5px] font-semibold">Agregar tarjeta</button>
            </div>
        @endif
    </x-configuracion.tarjeta>

    {{-- Facturas de la suscripción --}}
    <x-configuracion.tarjeta separacion="gap-[14px]">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="m-0 text-[15.5px] font-semibold">Historial de facturas</h2>
            <span class="text-[12.5px] text-gris">Las de la suscripción a Crokis Pro</span>
        </div>

        @if ($facturas !== [])
            <div class="flex flex-col">
                @foreach ($facturas as $factura)
                    <div class="flex flex-wrap items-center gap-3 py-3 border-b border-borde-suave last:border-b-0">
                        <span class="flex-none w-24 text-[13px] text-tinta tabular-nums">{{ $factura['fecha'] }}</span>
                        <span class="flex-1 min-w-[130px] text-[13px] text-tinta-suave">{{ $factura['concepto'] }}</span>
                        <span class="flex-none text-[13.5px] font-semibold text-tinta tabular-nums">{{ $factura['total'] }}</span>
                        <span class="flex-none inline-flex px-[10px] py-1 rounded-full text-[11.5px] font-semibold {{ $estadosDeFactura[$factura['estado']] ?? 'bg-superficie text-gris' }}">{{ $factura['etiqueta'] }}</span>
                        <a href="{{ route('taller.facturas.mostrar', $factura['uuid']) }}" target="_blank" rel="noopener" aria-label="Descargar la factura {{ $factura['numero'] }}" class="flex-none py-1 text-[12.5px] font-medium text-primario hover:text-primario-fuerte no-underline hover:underline">Descargar</a>
                    </div>
                @endforeach
            </div>
        @else
            <div class="flex flex-col items-center gap-[10px] px-5 py-[34px] rounded-xl border border-dashed border-primario-borde bg-superficie-clara text-center">
                <x-icono nombre="registro" tamano="34" trazo="1.7" class="text-gris-suave" />
                <span class="text-[14.5px] font-semibold text-tinta">Sin facturas todavía</span>
                <span class="max-w-[340px] text-[13px] leading-normal text-gris text-pretty">
                    @if ($esGratis)
                        Estás en el plan gratis, así que no hay nada que cobrar. Cuando pasés a un plan de pago, tus facturas van a aparecer acá.
                    @else
                        Todavía no se generó ninguna factura. Cuando se cobre tu suscripción, van a aparecer acá.
                    @endif
                </span>
            </div>
        @endif
    </x-configuracion.tarjeta>

    <x-configuracion.pie />

    {{-- Ventana «Cambiar de plan» --}}
    @if ($cambio)
        <x-modal id="plan-cambio" titulo="Cambiar de plan" subtitulo="Tu plan actual sigue igual hasta que Crokis confirme tu pago."
                 enviar="confirmarCambio" cerrar="cerrarCambio">
            @if ($aviso)
                <x-alerta tipo="error">{{ $aviso }}</x-alerta>
            @endif

            @if ($cambio['sinPlanes'])
                <x-alerta tipo="aviso" titulo="Por ahora no hay planes de pago">Cuando haya uno disponible, lo vas a poder pedir desde acá.</x-alerta>
            @else
                <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="plan-cambio-plan">
                    <span id="plan-cambio-plan" class="text-[13px] font-medium text-tinta">Plan</span>
                    <div class="flex flex-col gap-2">
                        @foreach ($cambio['opciones'] as $opcion)
                            <x-configuracion.opcion nombre="plan-cambio-plan" modelo="planElegido" :valor="$opcion['uuid']" :seleccionada="$opcion['uuid'] === $planElegido" :bloqueada="$opcion['bloqueado']">
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-[13.5px] font-semibold text-tinta">{{ $opcion['nombre'] }}</span>
                                    @if ($opcion['actual'])
                                        <span class="px-[9px] py-[2px] rounded-full bg-primario-suave text-[11px] font-semibold text-primario-fuerte">Tu plan actual</span>
                                    @endif
                                </span>
                                <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $opcion['detalle'] }}</span>
                                <span class="text-[12.5px] font-semibold text-primario tabular-nums">{{ $opcion['precio'] }}</span>
                            </x-configuracion.opcion>
                        @endforeach
                    </div>
                    <x-configuracion.error-campo :mensaje="$errors->first('planElegido')" />
                </div>

                @if ($cambio['aGratis'])
                    @if ($cambio['listo'])
                        <x-alerta tipo="aviso" titulo="Pasás al plan Gratis hoy">Dejás de pagar desde hoy y lo que usás ahora cabe en los límites de ese plan. No hay devoluciones ni prorrateo de lo que ya pagaste.</x-alerta>
                    @else
                        <x-alerta tipo="aviso" titulo="Todavía no cabés en el plan Gratis">
                            @foreach ($cambio['excesos'] as $exceso)
                                <span class="block">{{ $exceso }}</span>
                            @endforeach
                        </x-alerta>
                    @endif
                @elseif (isset($cambio['ciclos']))
                    <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="plan-cambio-ciclo">
                        <span id="plan-cambio-ciclo" class="text-[13px] font-medium text-tinta">Ciclo de cobro</span>
                        <div class="grid grid-cols-1 min-[480px]:grid-cols-2 gap-2">
                            @foreach ($cambio['ciclos'] as $ciclo)
                                <x-configuracion.opcion nombre="plan-cambio-ciclo" modelo="cicloElegido" :valor="$ciclo['valor']" :seleccionada="$ciclo['valor'] === $cicloElegido" :bloqueada="$ciclo['actual']">
                                    <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span class="text-[13.5px] font-semibold text-tinta">{{ $ciclo['etiqueta'] }}</span>
                                        @if ($ciclo['actual'])
                                            <span class="px-[9px] py-[2px] rounded-full bg-primario-suave text-[11px] font-semibold text-primario-fuerte">Ciclo actual</span>
                                        @endif
                                    </span>
                                    <span class="text-[12.5px] font-semibold text-primario tabular-nums">{{ $ciclo['precio'] }}</span>
                                    @if ($ciclo['nota'])
                                        <span class="text-[12px] leading-[1.45] text-gris">{{ $ciclo['nota'] }}</span>
                                    @endif
                                </x-configuracion.opcion>
                            @endforeach
                        </div>
                        <x-configuracion.error-campo :mensaje="$errors->first('cicloElegido')" />
                        @if ($cambio['esElVigente'])
                            <x-configuracion.error-campo mensaje="Ya tenés ese plan con ese ciclo de cobro. Elegí otro." />
                        @endif
                    </div>

                    <div class="flex flex-col gap-[7px]">
                        <label for="plan-cupon" class="text-[13px] font-medium text-tinta">Cupón (opcional)</label>

                        @if ($cuponAplicado)
                            <div class="flex items-center gap-[10px] px-[13px] py-[11px] rounded-[10px] border {{ $cambio['cupon'] ? 'bg-exito-suave border-exito-borde' : 'bg-coral-suave border-coral-borde' }}">
                                <span class="flex-1 min-w-0 text-[13px] leading-[1.45] text-pretty {{ $cambio['cupon'] ? 'text-exito-fuerte' : 'text-coral-fuerte' }}">
                                    @if ($cambio['cupon'])
                                        <strong class="font-semibold">{{ $cambio['cupon']->codigo }}</strong> aplicado: {{ $cambio['cupon']->descripcionDelDescuento() }}.
                                    @else
                                        <strong class="font-semibold">{{ $cuponAplicado }}</strong>: {{ $cambio['errorCupon'] }}
                                    @endif
                                </span>
                                <button type="button" wire:click="quitarCupon" class="flex-none min-h-9 px-1 text-[12.5px] font-semibold text-primario">Quitar</button>
                            </div>
                        @else
                            <div class="flex gap-2">
                                <input id="plan-cupon" type="text" wire:model="cupon" wire:keydown.enter.prevent="aplicarCupon" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Código del cupón"
                                       aria-invalid="{{ $errors->has('cupon') ? 'true' : 'false' }}"
                                       class="flex-1 min-w-0 h-[46px] box-border px-[13px] text-[15px] text-tinta uppercase bg-white border-[1.5px] rounded-[10px] outline-none placeholder:normal-case placeholder:text-gris-suave focus:border-primario focus:shadow-foco {{ $errors->has('cupon') ? 'border-error' : 'border-borde' }}">
                                <button type="button" wire:click="aplicarCupon" wire:loading.attr="disabled" wire:target="aplicarCupon"
                                        class="flex-none min-h-[46px] px-4 bg-white text-primario border-[1.5px] border-primario rounded-[10px] text-[14px] font-semibold hover:bg-superficie disabled:opacity-60">Aplicar</button>
                            </div>
                            <x-configuracion.error-campo :mensaje="$errors->first('cupon')" />
                        @endif
                    </div>

                    <div wire:loading.class="opacity-60" wire:target="planElegido, cicloElegido, aplicarCupon, quitarCupon"
                         class="flex flex-col px-[14px] py-1 rounded-xl border border-borde bg-superficie-clara">
                        <div class="flex items-baseline justify-between gap-3 py-[9px] border-b border-borde-suave">
                            <span class="min-w-0 text-[13px] text-tinta-suave">{{ $cambio['plan'] }} · {{ $cambio['ciclo']->etiqueta() }}</span>
                            <span class="flex-none text-[13px] font-semibold text-tinta tabular-nums">{{ $cambio['precio'] }}</span>
                        </div>
                        @if ($cambio['descuento'])
                            <div class="flex items-baseline justify-between gap-3 py-[9px] border-b border-borde-suave">
                                <span class="min-w-0 text-[13px] text-tinta-suave">Cupón {{ $cambio['cupon']->codigo }}</span>
                                <span class="flex-none text-[13px] font-semibold text-exito tabular-nums">− {{ $cambio['descuento'] }}</span>
                            </div>
                        @endif
                        <div class="flex items-baseline justify-between gap-3 py-[9px] border-b border-borde-suave">
                            <span class="min-w-0 text-[13px] text-tinta-suave">IVA (12 %)</span>
                            <span class="flex-none text-[13px] font-semibold text-tinta tabular-nums">{{ $cambio['iva'] }}</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 py-[11px]">
                            <span class="min-w-0 text-[13.5px] font-semibold text-tinta">Total del primer cobro</span>
                            <span class="flex-none text-[16px] font-bold text-primario tabular-nums">{{ $cambio['total'] }}</span>
                        </div>
                    </div>
                @endif
            @endif

            <x-slot:pie>
                <button type="submit" @disabled(! $cambio['listo']) wire:loading.attr="disabled" wire:target="confirmarCambio"
                        class="flex-1 min-h-12 bg-primario text-white rounded-[10px] text-[15px] font-semibold hover:brightness-[1.08] disabled:bg-primario-inactivo disabled:hover:brightness-100">{{ $cambio['aGratis'] ? 'Pasar al plan Gratis' : 'Solicitar cambio' }}</button>
                <button type="button" wire:click="cerrarCambio"
                        class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
            </x-slot:pie>
        </x-modal>
    @endif
</div>
