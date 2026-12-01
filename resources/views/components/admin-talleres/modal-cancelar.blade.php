{{-- «Cancelar» de los modales de la ficha de un taller. `cerrar` es la acción Livewire que cierra. --}}
@props(['cerrar'])

<button type="button" wire:click="{{ $cerrar }}"
        class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-medium hover:border-primario">Cancelar</button>
