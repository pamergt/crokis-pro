{{--
    Panel «Envío» de un pedido a domicilio. El estado vive en el componente:
    la forma de entrega, el transportista, el pago y la fase se envían al elegirlos
    (lo de abajo depende de ellos), y los textos al salir de cada campo.
--}}
<div>
    @if ($abierto)
        @php
            $enviable = $enlace !== null && (! $nacional || filled($guia));
        @endphp

        <x-entregas.panel id="envio" :titulo="$titulo" :subtitulo="$subtitulo" :guardable="$puedeGestionar">
            @error('pedido')
                <x-alerta tipo="error">{{ $message }}</x-alerta>
            @enderror

            {{-- Forma de entrega --}}
            <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="env-modo-titulo">
                <span id="env-modo-titulo" class="text-[13px] font-semibold text-tinta">Forma de entrega</span>
                @foreach ($modos as $opcion)
                    <label class="group/modo relative flex items-start gap-[11px] px-[13px] py-3 rounded-[11px] border-[1.5px] bg-white border-borde {{ $puedeGestionar ? 'cursor-pointer hover:border-primario' : '' }} has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                        <input type="radio" name="env-modo" wire:model.live="modo" value="{{ $opcion->value }}" @disabled(! $puedeGestionar) class="sr-only">
                        <span class="size-[22px] flex-none mt-0.5 rounded-full border-2 border-primario-borde bg-white flex items-center justify-center group-has-[:checked]/modo:border-primario">
                            <span class="size-2 rounded-full bg-transparent group-has-[:checked]/modo:bg-primario"></span>
                        </span>
                        <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                            <span class="text-[13.5px] font-semibold text-tinta">{{ $opcion->etiqueta() }}</span>
                            <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $opcion->pista() }}</span>
                        </span>
                    </label>
                @endforeach
                @error('modo')
                    <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>

            {{-- Transportista --}}
            <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="env-transportista-titulo">
                <span id="env-transportista-titulo" class="text-[13px] font-semibold text-tinta">Transportista</span>
                <div class="flex flex-wrap gap-2">
                    @foreach ($transportistas as $opcion)
                        <label class="relative flex items-center min-h-10 px-[14px] rounded-full border-[1.5px] bg-white border-borde text-[13px] text-tinta {{ $puedeGestionar ? 'cursor-pointer hover:border-primario' : '' }} has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:checked]:text-primario has-[:checked]:font-semibold has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                            <input type="radio" name="env-transportista" wire:model.live="transportista" value="{{ $opcion->clave }}" @disabled(! $puedeGestionar) class="sr-only">
                            {{ $opcion->nombre }}
                        </label>
                    @endforeach
                </div>
                @error('transportista')
                    <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>

            {{-- Datos del envío --}}
            <div class="flex flex-col gap-[14px]">
                @unless ($nacional)
                    <x-entregas.campo id="env-mensajero" modelo="mensajero" etiqueta="Nombre de quien lo lleva" placeholder="Luis Pérez" ayuda="Opcional: quién sale con el paquete." :largo="120" :bloqueado="! $puedeGestionar" />
                @endunless
                <x-entregas.campo id="env-guia" modelo="guia" etiqueta="Número de guía" placeholder="CE-884120" vivo :largo="60" :bloqueado="! $puedeGestionar"
                                  :ayuda="$nacional ? 'Es el número que le vas a mandar al cliente para rastrear.' : 'Opcional cuando entrega tu propio mensajero.'" />
                <x-entregas.campo id="env-dir" modelo="destino" etiqueta="Dirección y contacto de quien recibe" placeholder="Quetzaltenango, zona 3 · Ana Recinos" :bloqueado="! $puedeGestionar" />
                <x-entregas.campo id="env-llega" modelo="llegada" etiqueta="Fecha comprometida de llegada" placeholder="18 sep" vivo :largo="40" :bloqueado="! $puedeGestionar"
                                  ayuda="La que le prometiste al cliente, no la del transportista." />
                <x-entregas.campo id="env-bultos" modelo="bultos" etiqueta="Bultos" placeholder="4" inputmode="numeric" :largo="3" :bloqueado="! $puedeGestionar" />
                <x-entregas.campo id="env-peso" modelo="peso" etiqueta="Peso total en kilos" placeholder="32" inputmode="decimal" :largo="9" :bloqueado="! $puedeGestionar"
                                  ayuda="Es lo que te van a cobrar por flete." />
                @if ($puedeVerCosto)
                    <x-campo-dinero modelo="costoCentavos" etiqueta="Costo del envío" id="env-costo" :bloqueado="! $puedeGestionar" class="h-[46px]! px-[13px]! font-normal!" />
                @endif
            </div>

            {{-- Quién paga --}}
            <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="env-paga-titulo">
                <span id="env-paga-titulo" class="text-[13px] font-semibold text-tinta">¿Quién paga el envío?</span>
                <div class="flex gap-2">
                    @foreach ($pagan as $clave => $etiqueta)
                        <label class="relative flex-1 min-h-11 px-3 flex items-center justify-center text-center rounded-[10px] border-[1.5px] bg-white border-borde text-[13.5px] text-tinta {{ $puedeGestionar ? 'cursor-pointer hover:border-primario' : '' }} has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:checked]:text-primario has-[:checked]:font-semibold has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                            <input type="radio" name="env-paga" wire:model.live="paga" value="{{ $clave }}" @disabled(! $puedeGestionar) class="sr-only">
                            {{ $etiqueta }}
                        </label>
                    @endforeach
                </div>
                @error('paga')
                    <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>

            {{-- Mensaje al cliente --}}
            @if ($puedeGestionar)
                <div class="flex flex-col gap-[11px] p-[15px] rounded-[13px] bg-superficie-clara border border-primario-linea">
                    <div class="flex flex-col gap-[3px]">
                        <span class="text-[14px] font-semibold text-tinta">Mensaje al cliente</span>
                        <span class="text-[12.5px] leading-[1.45] text-gris text-pretty">El cliente no entra al sistema: le llega este WhatsApp con su número de guía para que rastree con el transportista.</span>
                    </div>
                    <div class="p-[13px] rounded-[11px] bg-white border border-borde whitespace-pre-line">
                        <span class="text-[12.5px] leading-[1.55] text-tinta-suave text-pretty">{{ $mensaje }}</span>
                    </div>
                    @if ($enviable)
                        <a href="{{ $enlace }}" target="_blank" rel="noopener noreferrer" wire:click="avisarCliente"
                           class="flex items-center justify-center gap-[9px] min-h-[46px] rounded-[10px] border-[1.5px] text-[14px] font-semibold no-underline {{ $avisado ? 'bg-exito-suave text-exito-fuerte hover:text-exito-fuerte border-exito-borde' : 'bg-primario text-white hover:text-white border-primario hover:brightness-[1.08]' }}">
                            <x-icono nombre="chat" tamano="17" trazo="2" />
                            {{ $avisado ? 'Mensaje enviado al cliente' : 'Enviar por WhatsApp' }}
                        </a>
                    @else
                        <button type="button" disabled
                                class="flex items-center justify-center gap-[9px] min-h-[46px] rounded-[10px] border-[1.5px] border-borde bg-superficie text-gris text-[14px] font-semibold">
                            <x-icono nombre="chat" tamano="17" trazo="2" />
                            {{ $nacional && blank($guia) ? 'Poné la guía para poder enviarlo' : 'El cliente no tiene teléfono registrado' }}
                        </button>
                    @endif
                </div>
            @endif

            {{-- Fase del envío --}}
            <div class="flex flex-col gap-[11px]" role="radiogroup" aria-labelledby="env-fase-titulo">
                <span id="env-fase-titulo" class="text-[13px] font-semibold text-tinta">Fase del envío</span>
                @foreach ($fases as $opcion)
                    @php
                        $hecha = $opcion->orden() <= $faseActual->orden();
                        $actual = $opcion === $faseActual;
                    @endphp
                    <label class="relative flex items-center gap-[11px] px-3 py-[10px] rounded-[10px] border-[1.5px] {{ $actual ? 'bg-primario-suave border-primario' : 'bg-white border-borde' }} {{ $puedeGestionar ? 'cursor-pointer hover:border-primario' : '' }} has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                        <input type="radio" name="env-fase" wire:model.live="fase" value="{{ $opcion->value }}" @disabled(! $puedeGestionar) class="sr-only">
                        <span class="size-[22px] flex-none rounded-full flex items-center justify-center {{ $hecha ? 'bg-primario text-white' : 'bg-borde-tenue text-primario-borde' }}">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </span>
                        <span class="flex-1 min-w-0 text-[13.5px] {{ $hecha ? 'text-tinta' : 'text-gris' }} {{ $actual ? 'font-semibold' : 'font-normal' }}">{{ $opcion->etiqueta() }}</span>
                        @if ($actual)
                            <span class="text-[11.5px] font-semibold text-primario">Fase actual</span>
                        @endif
                    </label>
                @endforeach
                @error('fase')
                    <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $message }}</p>
                @enderror
            </div>
        </x-entregas.panel>
    @endif
</div>
