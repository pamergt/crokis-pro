{{--
    Pie de cada paso: «Atrás», «Omitir por ahora» (solo pasos opcionales) y
    «Continuar», que muestra «Guardando…» mientras corre la acción `continuar`.
    Escritorio: en una fila; móvil: «Continuar» a todo el ancho debajo.
    Con `formulario`, «Continuar» envía el formulario del paso (que llama a `continuar`).
--}}
@props(['omitible' => false, 'formulario' => false])

<div class="flex-none border-t border-borde bg-white px-5 pt-[14px] pb-[18px] lg:px-11 lg:py-[18px]">
    <div class="w-full lg:max-w-[720px] mx-auto flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-[14px]">
        <div class="flex items-center gap-[14px]">
            <button type="button" wire:click="atras"
                    class="min-h-12 px-5 bg-white text-primario border-[1.5px] border-borde rounded-[10px] text-[15px] font-semibold transition-[border-color,background-color] duration-[140ms] ease-out hover:border-primario hover:bg-superficie">Atrás</button>
            @if ($omitible)
                <button type="button" wire:click="omitir"
                        class="min-h-11 bg-transparent border-0 p-0 text-[14px] font-medium text-primario hover:underline">Omitir por ahora</button>
            @endif
        </div>

        <button type="{{ $formulario ? 'submit' : 'button' }}" @unless ($formulario) wire:click="continuar" @endunless
                wire:loading.attr="disabled" wire:target="continuar"
                class="min-h-[50px] w-full lg:w-auto px-[30px] flex items-center justify-center gap-[10px] bg-primario text-white border-0 rounded-[10px] text-[15.5px] font-semibold shadow-boton transition-[filter,transform] duration-[140ms] ease-out hover:brightness-[1.08] hover:-translate-y-px active:translate-y-0 disabled:bg-primario-apagado disabled:shadow-none disabled:cursor-progress disabled:hover:brightness-100 disabled:hover:translate-y-0">
            <span wire:loading wire:target="continuar" class="size-[17px] rounded-full border-[2.5px] border-white/35 border-t-white animate-girar"></span>
            <span wire:loading.remove wire:target="continuar">Continuar</span>
            <span wire:loading wire:target="continuar">Guardando…</span>
        </button>
    </div>
</div>
