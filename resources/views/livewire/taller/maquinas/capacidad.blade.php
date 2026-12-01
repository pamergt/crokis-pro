{{--
    Máquinas y capacidad → Capacidad por técnica: lo declarado contra lo real
    medido, los límites de trabajo y un aviso según lo que está pasando.
--}}
<div class="flex flex-col gap-[18px]">
    <x-maquinas.barra vista="capacidad" :puedeGestionar="$puedeGestionar" />

    <div class="flex flex-col gap-4">
        <div class="flex items-start gap-[11px] px-[15px] py-[14px] rounded-xl bg-primario-suave border border-primario-linea">
            <svg class="flex-none mt-px text-primario" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
            <p class="m-0 text-[13px] leading-[1.5] text-primario-fuerte text-pretty">Estos límites salen de las máquinas que registrás y vos los podés ajustar. Crokis compara tu capacidad declarada con lo que realmente sale del taller cada semana y va afinando el número: eso es lo que usa para avisarte cuando una semana se satura.</p>
        </div>

        <div class="flex flex-wrap items-center gap-4 px-4 py-[13px] border border-borde rounded-[14px] bg-superficie-clara">
            <span class="flex items-center gap-2">
                <span class="size-3 rounded-[3px] bg-primario"></span>
                <span class="text-[12.5px] text-tinta-suave">Capacidad declarada por vos</span>
            </span>
            <span class="flex items-center gap-2">
                <span class="size-3 rounded-[3px] bg-coral"></span>
                <span class="text-[12.5px] text-tinta-suave">Capacidad real medida por Crokis</span>
            </span>
            <span class="ml-auto text-[12.5px] text-gris">Medición de las últimas 4 semanas</span>
        </div>

        <div class="flex flex-col gap-[14px]">
            @foreach ($tarjetas as $tarjeta)
                @php
                    $capacidad = $tarjeta['capacidad'];
                    $nota = $tarjeta['nota'];
                    $alerta = $capacidad->estaEnAlerta();
                    $sube = $capacidad->sugiereSubir();
                    $tonoDeLaNota = [
                        'alerta' => 'bg-coral-suave border-coral-borde text-coral-fuerte',
                        'bien' => 'bg-exito-suave border-exito-borde text-exito',
                        'neutro' => 'bg-superficie border-borde text-tinta-suave',
                    ][$nota['tono']];
                @endphp
                <article wire:key="capacidad-{{ $capacidad->clave }}"
                         class="flex flex-col gap-[14px] p-[18px] border rounded-2xl {{ $alerta ? 'border-coral-borde bg-[#FFFAF8]' : 'border-borde bg-white' }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex flex-col gap-1">
                            <h3 class="m-0 text-[15.5px] font-semibold text-tinta">{{ $capacidad->tecnica }}</h3>
                            <span class="text-[12.5px] text-gris">{{ $capacidad->maquinas === [] ? 'Sin máquinas registradas' : implode(' · ', $capacidad->maquinas) }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($puedeGestionar)
                                <button type="button" wire:click="ajustar('{{ $capacidad->clave }}', -1)" aria-label="Bajar capacidad declarada" wire:loading.attr="disabled" wire:target="ajustar"
                                        class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                </button>
                            @endif
                            <div class="flex flex-col items-center gap-px min-w-[104px]">
                                <span class="text-[17px] font-bold text-tinta tabular-nums leading-[1.2]">{{ number_format($capacidad->declarada) }} pzas</span>
                                <span class="text-[11px] text-gris">declaradas / semana</span>
                            </div>
                            @if ($puedeGestionar)
                                <button type="button" wire:click="ajustar('{{ $capacidad->clave }}', 1)" aria-label="Subir capacidad declarada" wire:loading.attr="disabled" wire:target="ajustar"
                                        class="size-[38px] flex-none flex items-center justify-center bg-white border-[1.5px] border-borde rounded-[9px] text-tinta-suave hover:border-primario">
                                    <x-icono nombre="mas" tamano="16" trazo="2.2" />
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-col gap-[9px]">
                        <div class="flex items-center gap-3">
                            <span class="flex-none w-[76px] lg:w-[92px] text-[12px] text-gris">Declarada</span>
                            <div class="flex-1 h-3 rounded-full bg-[#E7EFEF] overflow-hidden" role="img" aria-label="Capacidad declarada de {{ $capacidad->tecnica }}">
                                <div class="h-full rounded-full bg-primario" style="width: {{ $panel->ancho($capacidad->declarada) }}%"></div>
                            </div>
                            <span class="flex-none w-24 text-right text-[12.5px] font-semibold text-tinta tabular-nums">{{ number_format($capacidad->declarada) }} pzas</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="flex-none w-[76px] lg:w-[92px] text-[12px] text-gris">Real medida</span>
                            <div class="flex-1 h-3 rounded-full bg-[#E7EFEF] overflow-hidden" role="img" aria-label="Capacidad real medida de {{ $capacidad->tecnica }}">
                                <div class="h-full rounded-full {{ $sube ? 'bg-exito' : 'bg-coral' }}" style="width: {{ $capacidad->real === null ? 0 : $panel->ancho($capacidad->real) }}%"></div>
                            </div>
                            <span class="flex-none w-24 text-right text-[12.5px] font-semibold tabular-nums {{ $alerta ? 'text-coral-fuerte' : ($sube ? 'text-exito' : 'text-tinta-suave') }}">{{ $capacidad->real === null ? 'Sin medir' : number_format($capacidad->real).' pzas' }}</span>
                        </div>
                    </div>

                    @if ($capacidad->limites !== [])
                        <dl class="m-0 flex flex-wrap gap-4 pt-[13px] border-t border-borde-suave">
                            @foreach ($capacidad->limites as [$etiqueta, $valor])
                                <div class="flex flex-col gap-px">
                                    <dt class="text-[11.5px] text-gris">{{ $etiqueta }}</dt>
                                    <dd class="m-0 text-[13px] font-semibold text-tinta tabular-nums">{{ $valor }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif

                    <div class="flex items-start gap-[9px] px-3 py-[11px] rounded-[11px] border {{ $tonoDeLaNota }}">
                        @if ($nota['tono'] === 'alerta')
                            <x-icono nombre="alerta" tamano="15" trazo="2" class="mt-px" />
                        @else
                            <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
                        @endif
                        <p class="m-0 text-[12.5px] leading-[1.45] text-pretty">{{ $nota['texto'] }}</p>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</div>
