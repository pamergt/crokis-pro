{{-- Panel «Editar datos» de un cliente. Las reglas del dato viven en RegistroDeClientes. --}}
<x-clientes.cajon id="editar-cliente" titulo="Editar datos" enviar="guardar" cerrar="cerrar"
                  :subtitulo="$cliente->nombre.' · cliente desde '.$cliente->created_at->translatedFormat('F Y')">
    @error('cliente')
        <x-alerta tipo="error" class="mb-[14px]">{{ $message }}</x-alerta>
    @enderror

    <div class="grid grid-cols-2 gap-[14px]">
        <x-clientes.campo modelo="nombre" etiqueta="Nombre o razón social" class="col-span-2" />
        <x-clientes.selector modelo="tipo" etiqueta="Tipo de cliente" :opciones="$tipos" />
        <x-clientes.selector modelo="forma_pago" etiqueta="Forma de pago" :opciones="$formasDePago" />
        <x-clientes.campo modelo="contacto" etiqueta="Persona de contacto" />
        <x-clientes.campo modelo="puesto" etiqueta="Puesto" />
        <x-clientes.campo modelo="telefono" etiqueta="Teléfono" tipo="tel" />
        <x-clientes.campo modelo="nit" etiqueta="NIT" />
        <x-clientes.campo modelo="correo" etiqueta="Correo" tipo="email" class="col-span-2" />
        <x-clientes.campo modelo="direccion" etiqueta="Dirección" class="col-span-2" />
    </div>

    <div class="flex flex-col gap-[10px] mt-5 pt-4 border-t border-borde-suave">
        @if ($tienePedidos)
            <p class="m-0 text-[12.5px] leading-[1.45] text-gris text-pretty">Este cliente tiene pedidos, así que no se puede eliminar: perderías su historial.</p>
        @elseif ($confirmando)
            <p class="m-0 text-[13px] leading-[1.45] text-tinta text-pretty">¿Eliminar a {{ $cliente->nombre }} de tu cartera? Dejará de aparecer en tu lista de clientes.</p>
            <div class="flex gap-[10px]">
                <button type="button" wire:click="eliminar" wire:loading.attr="disabled" wire:target="eliminar"
                        class="min-h-[42px] px-4 bg-white text-error border-[1.5px] border-error-borde rounded-[10px] text-[13.5px] font-semibold hover:bg-error-suave disabled:opacity-60">Sí, eliminar</button>
                <button type="button" wire:click="cancelarEliminar"
                        class="min-h-[42px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[13.5px] font-medium hover:border-primario">No, dejarlo</button>
            </div>
        @else
            <button type="button" wire:click="pedirEliminar"
                    class="self-start min-h-[42px] px-0 bg-transparent border-0 text-[13px] font-medium text-error hover:underline">Eliminar cliente</button>
        @endif
    </div>

    <x-slot:pie>
        <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                class="flex-1 min-h-12 bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:cursor-not-allowed disabled:bg-primario-inactivo disabled:shadow-none">Guardar cambios</button>
        <button type="button" wire:click="cerrar"
                class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
    </x-slot:pie>
</x-clientes.cajon>
