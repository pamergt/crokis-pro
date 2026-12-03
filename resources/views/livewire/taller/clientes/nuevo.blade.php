{{-- Agregar cliente: datos de contacto y nota interna. Las reglas del dato viven en RegistroDeClientes. --}}
<x-clientes.pagina>
    <div class="flex flex-col gap-2">
        <x-clientes.volver :href="route('taller.clientes')" />
        <h2 class="m-0 text-[20px] lg:text-[24px] font-semibold tracking-[-.01em]">Agregar cliente</h2>
        <p class="m-0 text-[14px] leading-[1.55] text-gris text-pretty">Con el nombre y un teléfono ya podés cotizarle. Lo demás lo completás cuando lo tengás.</p>
    </div>

    <form wire:submit="guardar" novalidate class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-4 items-start">
        <div class="min-w-0 flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
            <span class="text-[15px] font-semibold">Datos del cliente</span>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
                <x-clientes.campo modelo="nombre" etiqueta="Nombre o razón social" placeholder="Colegio Belén" />
                <x-clientes.selector modelo="tipo" etiqueta="Tipo de cliente" :opciones="$tipos" />
                <x-clientes.campo modelo="contacto" etiqueta="Persona de contacto" placeholder="Ana Gómez" />
                <x-clientes.campo modelo="telefono" etiqueta="Teléfono" tipo="tel" placeholder="5548 2210" />
                <x-clientes.campo modelo="correo" etiqueta="Correo" tipo="email" placeholder="compras@empresa.gt" />
                <x-clientes.campo modelo="nit" etiqueta="NIT" placeholder="2841902-6 o CF" />
                <x-clientes.campo modelo="direccion" etiqueta="Dirección" placeholder="5a avenida 12-40, zona 9" />
                <x-clientes.selector modelo="forma_pago" etiqueta="Forma de pago acordada" :opciones="$formasDePago" />
            </div>
            <x-clientes.area modelo="nota" etiqueta="Nota interna" placeholder="Cómo paga, quién autoriza, mañas del arte…" />
        </div>

        <div class="min-w-0 flex flex-col gap-4">
            <div class="flex flex-col gap-[11px] p-[18px] border border-primario-linea rounded-2xl bg-superficie-clara">
                <div class="flex items-center gap-[11px]">
                    <span class="size-[34px] flex-none rounded-[10px] bg-primario-suave flex items-center justify-center">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"></rect><path d="M8 11V8a4 4 0 0 1 8 0v3"></path></svg>
                    </span>
                    <span class="text-[15px] font-semibold">Tu cartera es privada</span>
                </div>
                <span class="text-[13px] leading-[1.55] text-tinta-suave text-pretty">Los datos de tus clientes quedan solo en tu taller. No se comparten con otros talleres ni se usan para contactarlos por fuera.</span>
            </div>
            <div class="flex flex-col gap-[10px]">
                <button type="submit" wire:loading.attr="disabled" wire:target="guardar"
                        class="min-h-[50px] bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08] disabled:cursor-not-allowed disabled:bg-primario-inactivo disabled:shadow-none">Guardar cliente</button>
                <a href="{{ route('taller.clientes') }}"
                   class="min-h-[46px] flex items-center justify-center bg-transparent text-gris hover:text-gris no-underline text-[13.5px] font-medium">Cancelar</a>
            </div>
        </div>
    </form>
</x-clientes.pagina>
