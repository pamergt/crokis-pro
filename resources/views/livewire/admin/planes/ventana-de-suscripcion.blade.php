{{-- Ventana para gestionar la suscripción de un taller. `$ventana` viene de ListaDeSuscripciones::ventana(). --}}
<x-admin.modal id="suscripcion" :titulo="'Suscripción de '.$ventana['taller']" :subtitulo="'Ahora: '.$ventana['actual'].'. El cambio aplica desde hoy y queda en la bitácora.'"
               enviar="cambiarPlan" cerrar="cerrarModal">

    @if ($aviso)
        <x-alerta tipo="error">{{ $aviso }}</x-alerta>
    @endif

    <div class="flex flex-col gap-[6px]">
        <label for="sus-plan" class="text-[12.5px] font-medium text-tinta">Plan</label>
        <select id="sus-plan" wire:model.live="planElegido"
                class="w-full h-11 px-[11px] text-[14.5px] text-tinta bg-white border-[1.5px] rounded-[9px] outline-none cursor-pointer focus:border-primario focus:shadow-foco {{ $errors->has('planElegido') ? 'border-error' : 'border-borde' }}">
            @foreach ($ventana['planes'] as $opcion)
                <option value="{{ $opcion->uuid }}">{{ $opcion->nombre }}{{ $opcion->visible ? '' : ' · Oculto' }}</option>
            @endforeach
        </select>
        @error('planElegido')
            <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
        @enderror
    </div>

    <div class="flex flex-col gap-[6px]">
        <label for="sus-ciclo" class="text-[12.5px] font-medium text-tinta">Ciclo de cobro</label>
        <select id="sus-ciclo" wire:model="cicloElegido"
                class="w-full h-11 px-[11px] text-[14.5px] text-tinta bg-white border-[1.5px] rounded-[9px] outline-none cursor-pointer focus:border-primario focus:shadow-foco {{ $errors->has('cicloElegido') ? 'border-error' : 'border-borde' }}">
            @foreach ($ventana['ciclos'] as $ciclo)
                <option value="{{ $ciclo->value }}">{{ $ciclo->etiqueta() }}</option>
            @endforeach
        </select>
        @error('cicloElegido')
            <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
        @enderror
    </div>

    @if ($ventana['pendiente'] || ! $ventana['cancelada'])
        <div class="flex flex-col gap-2 pt-[14px] border-t border-borde">
            @if ($ventana['pendiente'])
                <button type="button" wire:click="marcarPagada"
                        class="min-h-[44px] px-4 bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold hover:border-primario">Marcar como pagada</button>
            @endif
            @unless ($ventana['cancelada'])
                <button type="button" wire:click="cancelar" wire:confirm="¿Cancelar la suscripción de {{ $ventana['taller'] }}? El taller deja de tener un plan en curso."
                        class="min-h-[44px] px-4 bg-white text-coral-fuerte border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold hover:border-coral-fuerte">Cancelar suscripción</button>
            @endunless
        </div>
    @endif

    <x-slot:pie>
        <button type="submit"
                class="flex-1 min-h-[46px] bg-primario text-white border-0 rounded-[9px] text-[14.5px] font-semibold hover:brightness-[1.08]">Cambiar plan</button>
        <button type="button" wire:click="cerrarModal"
                class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[14px] font-medium hover:border-primario">Cerrar</button>
    </x-slot:pie>
</x-admin.modal>
