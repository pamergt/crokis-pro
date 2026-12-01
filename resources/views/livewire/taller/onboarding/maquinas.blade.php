{{-- Asistente de alta → Máquinas (opcional): lista, formulario de alta o edición y «Agregar máquina». --}}
<div class="flex-1 min-w-0 min-h-0 flex flex-col">
    <x-onboarding.cuerpo paso="maquinas">
        <div class="flex flex-col gap-4">
            @if ($errors->has('maquina'))
                <x-alerta>{{ $errors->first('maquina') }}</x-alerta>
            @endif

            @if ($lista !== [])
                <div class="flex flex-col gap-[10px]">
                    @foreach ($lista as $maquina)
                        <div wire:key="maquina-{{ $maquina['uuid'] }}" class="flex items-center gap-[13px] px-4 py-[14px] border border-borde rounded-xl">
                            <span class="size-[38px] flex-none rounded-[9px] bg-superficie flex items-center justify-center">
                                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="7" width="16" height="11" rx="2"></rect><path d="M8 7V4h8v3M9 18v2M15 18v2"></path></svg>
                            </span>
                            <div class="flex-1 min-w-0 flex flex-col gap-[3px]">
                                <span class="text-[14.5px] font-semibold text-tinta [overflow-wrap:anywhere]">{{ $maquina['nombre'] }}</span>
                                <span class="text-[13px] text-gris [overflow-wrap:anywhere]">{{ $maquina['detalle'] }}</span>
                            </div>
                            <div class="flex gap-[6px]">
                                <button type="button" wire:click="editar('{{ $maquina['uuid'] }}')" aria-label="Editar {{ $maquina['nombre'] }}"
                                        class="size-11 lg:size-[38px] flex items-center justify-center bg-white border border-borde rounded-[9px] text-gris hover:border-primario hover:text-primario">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg>
                                </button>
                                <button type="button" wire:click="eliminar('{{ $maquina['uuid'] }}')" aria-label="Eliminar {{ $maquina['nombre'] }}"
                                        class="size-11 lg:size-[38px] flex items-center justify-center bg-white border border-borde rounded-[9px] text-gris hover:border-error hover:text-error">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"></path></svg>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($formularioAbierto)
                <form wire:submit="guardar" novalidate class="flex flex-col gap-4 p-[18px] border-[1.5px] border-primario-borde rounded-[14px] bg-superficie-clara">
                    <span class="text-[14.5px] font-semibold text-tinta">{{ $editando === null ? 'Nueva máquina' : 'Editar máquina' }}</span>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                        <x-onboarding.campo id="ob-mtipo" etiqueta="Tipo de máquina" select wire:model.live="tipo" :error="$errors->first('tipo')">
                            <option value="">Elegí el tipo</option>
                            @foreach ($grupos as $grupo => $tipos)
                                <optgroup label="{{ $grupo }}">
                                    @foreach ($tipos as $nombreDelTipo)
                                        <option value="{{ $nombreDelTipo }}">{{ $nombreDelTipo }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                            <option value="Otra">Otra — la escribo yo</option>
                        </x-onboarding.campo>
                        <x-onboarding.campo id="ob-mcant" etiqueta="Cantidad" wire:model="cantidad" type="text" inputmode="numeric" placeholder="1" maxlength="2"
                                            :error="$errors->first('cantidad')" />
                    </div>

                    @if ($tipo === 'Otra')
                        <x-onboarding.campo id="ob-motra" etiqueta="¿Qué máquina es?" wire:model="otra" type="text" placeholder="Por ejemplo: prensa de tampografía" maxlength="80"
                                            :error="$errors->first('otra')" />
                    @endif

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                        <x-onboarding.campo id="ob-mmarca" etiqueta="Marca y modelo" opcional wire:model="marca" type="text" placeholder="Por ejemplo: Brother GTX600" maxlength="60"
                                            :error="$errors->first('marca')" />
                        <x-onboarding.campo id="ob-mspecs" etiqueta="Detalles útiles" opcional wire:model="detalles" type="text" :placeholder="$pista" maxlength="60"
                                            :error="$errors->first('detalles')" />
                    </div>

                    <div class="flex flex-wrap gap-[10px]">
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                                class="min-h-11 px-5 bg-primario text-white border-0 rounded-[10px] text-[14.5px] font-semibold hover:brightness-[1.08] disabled:bg-primario-apagado">Guardar máquina</button>
                        <button type="button" wire:click="cancelar"
                                class="min-h-11 px-5 bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-semibold hover:border-primario hover:text-primario">Cancelar</button>
                    </div>
                </form>
            @else
                <button type="button" wire:click="abrir"
                        class="flex items-center justify-center gap-[9px] min-h-[52px] bg-white text-primario border-[1.5px] border-dashed border-primario-borde rounded-xl text-[14.5px] font-semibold hover:border-primario hover:bg-superficie">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    Agregar máquina
                </button>
            @endif
        </div>
    </x-onboarding.cuerpo>

    <x-onboarding.pie omitible />
</div>
