{{-- Ventana «Agregar transportista» / «Editar transportista». --}}
<x-admin.modal id="transportista" :titulo="$ventana['nuevo'] ? 'Agregar transportista' : 'Editar transportista'"
               :subtitulo="$ventana['nuevo'] ? 'Se suma a la lista que ven todos los talleres al registrar un envío.' : 'Los cambios les llegan a todos los talleres.'"
               enviar="guardarTransportista" cerrar="cerrarVentana" separacion="gap-[15px]" x-data="{ seguro: false }">

    <x-admin.campo nombre="nombre" etiqueta="Nombre" placeholder="Cargo Expreso" autocomplete="off" maxlength="80" />
    <x-admin.campo nombre="cobertura" etiqueta="Cobertura" placeholder="Nacional · toda Guatemala" autocomplete="off" maxlength="120" />
    <x-admin.campo nombre="prefijo" etiqueta="Prefijo de la guía" placeholder="CE-" autocomplete="off" maxlength="12" class="uppercase" />
    <x-admin.campo nombre="rastreo" etiqueta="Rastreo" placeholder="cargoexpreso.com/rastreo" autocomplete="off" maxlength="160" />

    @error('transportista')
        <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
    @enderror

    @if ($ventana['fijo'])
        <p class="m-0 text-[12px] leading-[1.45] text-gris text-pretty">«{{ $ventana['nombre'] }}» siempre está disponible: no se puede apagar ni borrar.</p>
    @endif

    <x-slot:pie>
        <button type="submit"
                class="flex-1 min-h-[46px] bg-primario text-white border-0 rounded-[9px] text-[14.5px] font-semibold hover:brightness-[1.08]">{{ $ventana['nuevo'] ? 'Agregar transportista' : 'Guardar cambios' }}</button>
        @if ($ventana['puedeBorrar'])
            <button type="button" x-show="! seguro" x-on:click="seguro = true"
                    class="flex-none min-h-[46px] px-4 bg-white text-coral-fuerte border-[1.5px] border-error-borde rounded-[9px] text-[14px] font-medium hover:bg-error-suave">Borrar</button>
            <button type="button" x-cloak x-show="seguro" wire:click="eliminar"
                    class="flex-none min-h-[46px] px-4 bg-error text-white border-0 rounded-[9px] text-[14px] font-semibold hover:brightness-[1.08]">Sí, borrar</button>
        @endif
        <button type="button" wire:click="cerrarVentana"
                class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[14px] font-medium hover:border-primario">Cancelar</button>
    </x-slot:pie>
</x-admin.modal>
