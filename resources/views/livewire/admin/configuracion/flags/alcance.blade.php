{{-- Ventana «Alcance»: a quién le llega una función cuando está encendida. --}}
<x-admin.modal id="alcance" titulo="Alcance de la función" :subtitulo="$ventana['etiqueta'].' · '.$ventana['clave']"
               enviar="guardarAlcance" cerrar="cerrarVentana" separacion="gap-[15px]">

    <div role="radiogroup" aria-labelledby="alcance-etiqueta" class="flex flex-col gap-2">
        <span id="alcance-etiqueta" class="text-[12.5px] font-medium text-tinta">¿A quién le llega?</span>

        @foreach ($alcances as $modo => [$nombre, $explicacion])
            <label wire:key="alcance-{{ $modo }}"
                   class="group flex items-start gap-[11px] px-[14px] py-3 rounded-[11px] bg-white border-[1.5px] border-borde cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                <input type="radio" name="alcance" value="{{ $modo }}" wire:model.live="alcance" class="sr-only">
                <span class="size-[22px] flex-none mt-0.5 rounded-full border-2 border-primario-borde bg-white flex items-center justify-center group-has-[:checked]:border-primario">
                    <span class="size-2 rounded-full group-has-[:checked]:bg-primario"></span>
                </span>
                <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                    <span class="text-[13.5px] font-semibold text-tinta">{{ $nombre }}</span>
                    <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $explicacion }}</span>
                </span>
            </label>
        @endforeach

        @error('alcance')
            <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
        @enderror
    </div>

    @if ($alcance === 'planes')
        <fieldset class="m-0 p-0 border-0 min-w-0 flex flex-col gap-2">
            <legend class="p-0 mb-2 text-[12.5px] font-medium text-tinta">Planes que la reciben</legend>

            @foreach ($ventana['planes'] as $plan)
                <label wire:key="plan-{{ $plan->clave }}"
                       class="flex items-center gap-[11px] min-h-[44px] px-[14px] rounded-[11px] bg-white border-[1.5px] border-borde cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                    <input type="checkbox" value="{{ $plan->clave }}" wire:model="planes" class="size-4 flex-none accent-primario">
                    <span class="text-[13.5px] font-medium text-tinta">{{ $plan->nombre }}</span>
                </label>
            @endforeach

            @error('planes')
                <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
            @enderror
        </fieldset>
    @elseif ($alcance === 'talleres')
        <div class="flex flex-col gap-2">
            <label for="alcance-buscar-taller" class="text-[12.5px] font-medium text-tinta">Talleres que la reciben</label>

            @if ($ventana['elegidos']->isNotEmpty())
                <ul class="m-0 p-0 list-none flex flex-wrap gap-[6px]">
                    @foreach ($ventana['elegidos'] as $taller)
                        <li wire:key="elegido-{{ $taller->uuid }}" class="flex items-center gap-1 min-h-[34px] pl-3 pr-1 rounded-full bg-primario-suave text-primario text-[12.5px] font-semibold">
                            {{ $taller->nombre }}
                            <button type="button" wire:click="quitarTaller('{{ $taller->uuid }}')" aria-label="Quitar {{ $taller->nombre }}"
                                    class="size-[34px] lg:size-[26px] flex items-center justify-center rounded-full bg-transparent border-0 text-primario hover:bg-white">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif

            <input id="alcance-buscar-taller" type="text" wire:model.live.debounce.250ms="buscarTaller" placeholder="Buscá un taller por su nombre" autocomplete="off"
                   class="w-full h-11 px-3 text-[14.5px] text-tinta bg-white border-[1.5px] border-borde rounded-[9px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco">

            @if ($ventana['sugeridos']->isNotEmpty())
                <ul class="m-0 p-0 list-none flex flex-col border border-borde rounded-[11px] overflow-hidden">
                    @foreach ($ventana['sugeridos'] as $taller)
                        <li wire:key="sugerido-{{ $taller->uuid }}" class="border-b border-borde-suave last:border-b-0">
                            <button type="button" wire:click="agregarTaller('{{ $taller->uuid }}')"
                                    class="w-full flex items-center justify-between gap-2 min-h-[44px] px-3 bg-white border-0 text-left text-[13px] text-tinta hover:bg-superficie">
                                {{ $taller->nombre }}
                                <span class="text-[11.5px] font-semibold text-primario">Agregar</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @elseif (trim($buscarTaller) !== '')
                <span class="text-[12px] text-gris">Ningún taller nuevo coincide con esa búsqueda.</span>
            @endif

            @error('talleres')
                <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
            @enderror
        </div>
    @endif

    <x-slot:pie>
        <button type="submit"
                class="flex-1 min-h-[46px] bg-primario text-white border-0 rounded-[9px] text-[14.5px] font-semibold hover:brightness-[1.08]">Guardar alcance</button>
        <button type="button" wire:click="cerrarVentana"
                class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[14px] font-medium hover:border-primario">Cancelar</button>
    </x-slot:pie>
</x-admin.modal>
