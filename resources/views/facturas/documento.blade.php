{{--
    El comprobante de cobro de la suscripción del taller, para leer en pantalla, imprimir o guardar
    como PDF desde el navegador. NO es una factura electrónica (FEL): por eso no se titula «Factura»
    y al pie lleva la leyenda que lo aclara. `$factura` sale de DocumentoDeFactura. En pantalla es
    una hoja sobre fondo gris; al imprimir (`print:`) queda solo la hoja, sin la barra de acciones.
--}}
@php
    $estados = [
        'pagada' => 'bg-exito-suave text-exito',
        'pendiente' => 'bg-ambar-suave text-ambar-fuerte',
        'anulada' => 'bg-coral-suave text-coral-fuerte',
    ];
    $anulada = $factura['estado'] === 'anulada';
@endphp

<x-layouts.base :titulo="'Comprobante de cobro '.$factura['numero']" cuerpo="bg-superficie print:bg-white">
    <div class="min-h-dvh px-4 py-5 lg:py-8 leading-[normal]">
        <div class="w-full max-w-[760px] mx-auto flex flex-col gap-4">

            {{-- Acciones: no salen al imprimir --}}
            <div class="print:hidden flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('taller.configuracion', 'plan') }}" class="inline-flex items-center gap-[7px] min-h-11 lg:min-h-0 text-[13px] font-medium text-primario hover:text-primario-fuerte no-underline">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    Volver a Plan y facturación
                </a>
                <button type="button" x-data x-on:click="window.print()"
                        class="flex items-center justify-center gap-2 min-h-11 lg:min-h-[42px] px-4 bg-primario text-white border-0 rounded-[9px] text-[13.5px] font-semibold shadow-boton hover:brightness-[1.08] cursor-pointer">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                    Imprimir o guardar como PDF
                </button>
            </div>

            <article aria-labelledby="comprobante-titulo"
                     class="flex flex-col gap-6 p-5 lg:p-10 bg-white border border-borde rounded-[14px] print:border-0 print:rounded-none print:p-0">

                {{-- Encabezado --}}
                <header class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 pb-5 border-b border-borde">
                    <img src="{{ asset('img/crokis-pro.png') }}" alt="{{ $factura['emisor']['nombre'] }}" class="h-8 w-auto block">
                    <div class="flex flex-col items-start lg:items-end gap-[6px]">
                        <h1 id="comprobante-titulo" class="m-0 text-[21px] font-semibold tracking-[-.01em] leading-tight">Comprobante de cobro</h1>
                        <p class="m-0 text-[13px] text-tinta-suave">Referencia <strong class="font-semibold text-tinta tabular-nums">{{ $factura['numero'] }}</strong></p>
                        <span class="inline-flex px-[10px] py-1 rounded-full text-[11.5px] font-semibold {{ $estados[$factura['estado']] ?? 'bg-superficie text-gris' }}">{{ $factura['etiqueta'] }}</span>
                    </div>
                </header>

                @if ($anulada)
                    <p role="note" class="m-0 px-[14px] py-[11px] rounded-[10px] bg-coral-suave border border-coral-borde text-[13px] leading-normal text-coral-fuerte">Este comprobante está anulado: no hay nada que pagar por él.</p>
                @endif

                {{-- Fechas --}}
                <dl class="m-0 flex flex-wrap gap-x-8 gap-y-3">
                    <div class="flex flex-col gap-0.5">
                        <dt class="text-[11.5px] text-gris">Fecha de emisión</dt>
                        <dd class="m-0 text-[13.5px] font-medium text-tinta">{{ $factura['fecha'] }}</dd>
                    </div>
                    @if ($factura['periodo'])
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[11.5px] text-gris">Periodo que cubre</dt>
                            <dd class="m-0 text-[13.5px] font-medium text-tinta">{{ $factura['periodo'] }}</dd>
                        </div>
                    @endif
                    @if ($factura['pagadaEl'])
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[11.5px] text-gris">Pagada el</dt>
                            <dd class="m-0 text-[13.5px] font-medium text-tinta">{{ $factura['pagadaEl'] }}</dd>
                        </div>
                    @endif
                </dl>

                {{-- Emisor y receptor --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <section aria-labelledby="factura-emisor" class="flex flex-col gap-1">
                        <h2 id="factura-emisor" class="m-0 text-[11.5px] font-medium text-gris">Emite</h2>
                        <span class="text-[14px] font-semibold text-tinta [overflow-wrap:anywhere]">{{ $factura['emisor']['razonSocial'] ?? $factura['emisor']['nombre'] }}</span>
                        @if ($factura['emisor']['nit'])
                            <span class="text-[13px] text-tinta-suave">NIT {{ $factura['emisor']['nit'] }}</span>
                        @endif
                        @if ($factura['emisor']['direccion'])
                            <span class="text-[13px] text-tinta-suave [overflow-wrap:anywhere]">{{ $factura['emisor']['direccion'] }}</span>
                        @endif
                        @foreach ($factura['emisor']['datos'] as $dato)
                            <span class="text-[13px] text-tinta-suave [overflow-wrap:anywhere]">{{ $dato }}</span>
                        @endforeach
                    </section>
                    <section aria-labelledby="factura-receptor" class="flex flex-col gap-1">
                        <h2 id="factura-receptor" class="m-0 text-[11.5px] font-medium text-gris">Cobrado a</h2>
                        <span class="text-[14px] font-semibold text-tinta">{{ $factura['receptor']['nombre'] }}</span>
                        @if ($factura['receptor']['nit'])
                            <span class="text-[13px] text-tinta-suave">NIT {{ $factura['receptor']['nit'] }}</span>
                        @endif
                        @foreach ($factura['receptor']['datos'] as $dato)
                            <span class="text-[13px] text-tinta-suave [overflow-wrap:anywhere]">{{ $dato }}</span>
                        @endforeach
                    </section>
                </div>

                {{-- Concepto y montos --}}
                <section aria-labelledby="factura-detalle" class="flex flex-col">
                    <h2 id="factura-detalle" class="sr-only">Detalle</h2>
                    <div class="flex items-baseline justify-between gap-4 pb-2 border-b border-borde text-[11.5px] text-gris">
                        <span>Concepto</span>
                        <span>Importe</span>
                    </div>
                    <div class="py-[14px] border-b border-borde-suave text-[13.5px] text-tinta">{{ $factura['concepto'] }}</div>

                    <dl class="m-0 self-end w-full sm:w-[320px] flex flex-col pt-2 {{ $anulada ? 'opacity-60 line-through' : '' }}">
                        @foreach ($factura['lineas'] as $linea)
                            <div class="flex items-baseline justify-between gap-4 py-[7px] {{ $linea['fuerte'] ? 'mt-1 pt-3 border-t border-borde' : '' }}">
                                <dt class="{{ $linea['fuerte'] ? 'text-[14.5px] font-semibold text-tinta' : 'text-[13px] text-tinta-suave' }}">{{ $linea['etiqueta'] }}</dt>
                                <dd class="m-0 tabular-nums {{ $linea['fuerte'] ? 'text-[17px] font-bold text-tinta' : 'text-[13px] text-tinta' }}">{{ $linea['valor'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                {{-- Cómo pagar: solo mientras el cobro está pendiente. Texto plano, escapado, con sus saltos de línea. --}}
                @if ($factura['instrucciones'])
                    <section aria-labelledby="comprobante-pago" class="flex flex-col gap-[6px] px-[14px] py-3 rounded-[10px] bg-superficie-clara border border-borde">
                        <h2 id="comprobante-pago" class="m-0 text-[13px] font-semibold text-tinta">Cómo pagar</h2>
                        <p class="m-0 text-[13px] leading-[1.55] text-tinta [overflow-wrap:anywhere] whitespace-pre-line">{{ $factura['instrucciones'] }}</p>
                    </section>
                @endif

                <div class="flex flex-col gap-1 pt-4 border-t border-borde-suave text-[12px] leading-normal text-gris text-pretty">
                    <p class="m-0">Cobro de la suscripción de tu taller a {{ $factura['emisor']['nombre'] }}. Los montos están en quetzales (Q); el total incluye el IVA detallado arriba.</p>
                    <p class="m-0 font-medium text-tinta-suave">{{ $factura['leyenda'] }}</p>
                </div>
            </article>
        </div>
    </div>
</x-layouts.base>
