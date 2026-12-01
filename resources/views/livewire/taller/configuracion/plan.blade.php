{{--
    Configuración → Plan y facturación. Todo lo que se ve sale de la base;
    las acciones que dependen de la pasarela de pagos están dibujadas pero
    deshabilitadas hasta que se conecte.
--}}
@php
    $sinPasarela = 'Disponible cuando se conecte la pasarela de pagos';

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

    <div class="flex items-start gap-[11px] px-[15px] py-[13px] rounded-xl bg-primario-suave border border-primario-linea">
        <svg class="flex-none mt-px" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
        <span class="text-[13px] leading-normal text-primario-fuerte text-pretty">Acá está lo que tu taller paga por usar Crokis Pro. El dinero que te pagan tus clientes por los pedidos se maneja en Finanzas.</span>
    </div>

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
            <div class="flex flex-wrap gap-[10px]">
                <button type="button" disabled title="{{ $sinPasarela }}"
                        class="min-h-11 flex-[1_1_100%] lg:flex-none px-[18px] bg-primario text-white rounded-[10px] text-[14px] font-semibold shadow-boton">{{ $esGratis ? 'Ver planes de pago' : 'Cambiar de plan' }}</button>
                @if (! $esGratis && $plan['activo'])
                    <button type="button" disabled title="{{ $sinPasarela }}"
                            class="min-h-11 flex-[1_1_100%] lg:flex-none px-[18px] bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[14px] font-semibold">Cancelar suscripción</button>
                @endif
            </div>
        @endif
    </section>

    {{-- Tarjetas guardadas --}}
    <x-configuracion.tarjeta separacion="gap-[14px]">
        <div class="flex flex-wrap items-center justify-between gap-[10px]">
            <h2 class="m-0 text-[15.5px] font-semibold">Método de pago</h2>
            <button type="button" disabled title="{{ $sinPasarela }}"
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
                    <button type="button" disabled title="{{ $sinPasarela }}"
                            class="flex-none min-h-[38px] px-[13px] bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold">Usar esta</button>
                @endif
                <button type="button" disabled aria-label="Quitar tarjeta"
                        title="{{ match (true) {
                            $tarjeta->principal => 'Es la tarjeta que cobra la suscripción. Marcá otra como principal para poder quitarla.',
                            $fija => 'Necesitás al menos una tarjeta guardada para cobrar la suscripción.',
                            default => $sinPasarela,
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
                <span class="flex-1 min-w-[170px] text-[13px] leading-normal text-tinta-suave text-pretty">Todavía no hay tarjeta guardada. La vas a necesitar cuando pasés a un plan de pago.</span>
                <button type="button" disabled title="{{ $sinPasarela }}"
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
                        <button type="button" disabled title="{{ $sinPasarela }}" class="flex-none p-0 text-[12.5px] font-medium text-primario">Descargar</button>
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
</div>
