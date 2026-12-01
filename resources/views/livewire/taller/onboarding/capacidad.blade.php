{{-- Asistente de alta → Capacidad: piezas por semana y límites de cada técnica elegida. --}}
<div class="flex-1 min-w-0 min-h-0 flex flex-col">
    <form wire:submit="continuar" novalidate class="contents">
        <x-onboarding.cuerpo paso="capacidad">
            <div class="flex flex-col gap-4">
                <div class="flex gap-[11px] p-[14px] rounded-xl bg-superficie border border-borde">
                    <svg class="flex-none mt-px" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="11"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                    <p class="m-0 text-[13.5px] leading-[1.55] text-tinta-suave">Es aproximado — lo vas a poder ajustar cuando quieras. Con el tiempo, el sistema afina esto con tus pedidos reales.</p>
                </div>

                @foreach ($filas as $fila)
                    <div wire:key="capacidad-{{ $fila['clave'] }}" class="flex flex-col gap-4 p-[18px] border border-borde rounded-[14px]">
                        <div class="flex items-center gap-[11px]">
                            <span class="size-[34px] flex-none rounded-[9px] bg-superficie flex items-center justify-center">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $fila['icono'][0] }}"></path><path d="{{ $fila['icono'][1] }}"></path></svg>
                            </span>
                            <span class="text-[15px] font-semibold text-tinta">{{ $fila['etiqueta'] }}</span>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                            <x-onboarding.campo id="ob-{{ $fila['clave'] }}-cap" etiqueta="Capacidad por semana" unidad="piezas"
                                                wire:model="capacidades.{{ $fila['clave'] }}.piezas" type="text" inputmode="numeric" placeholder="450" maxlength="9"
                                                :error="$errors->first('capacidades.'.$fila['clave'].'.piezas')" error-compacto />
                            @foreach ($fila['campos'] as $indice => $campo)
                                <x-onboarding.campo id="ob-{{ $fila['clave'] }}-lim{{ $indice }}" :etiqueta="$campo['etiqueta']" :unidad="$campo['unidad'] ?: null"
                                                    wire:model="capacidades.{{ $fila['clave'] }}.limites.{{ $indice }}" type="text" :placeholder="$campo['ejemplo']" maxlength="60"
                                                    :error="$errors->first('capacidades.'.$fila['clave'].'.limites.'.$indice)" error-compacto />
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </x-onboarding.cuerpo>

        <x-onboarding.pie formulario />
    </form>
</div>
