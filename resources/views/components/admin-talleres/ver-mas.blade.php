{{-- «Ver más talleres»: trae otra tanda de la lista o de las tarjetas de capacidad. --}}
<div class="flex justify-center">
    <button type="button" wire:click="verMas" wire:loading.attr="disabled" wire:target="verMas"
            class="min-h-[44px] px-5 bg-white text-primario border-[1.5px] border-borde rounded-[9px] text-[13.5px] font-semibold hover:border-primario disabled:opacity-60">Ver más talleres</button>
</div>
