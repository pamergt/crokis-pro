{{-- Modal «Invitar usuario interno»: correo de Crokis y rol en el panel. --}}
<x-admin.modal id="invitar-interno" titulo="Invitar usuario interno" subtitulo="Le llega un correo con el enlace para entrar al panel de Crokis."
               enviar="invitar" cerrar="cerrarModal" separacion="gap-[15px]"
               x-data="formularioInterno({ dominio: '{{ $dominio }}', superAdmin: '{{ \App\Enums\ClaveRol::SuperAdmin->value }}' })">

    <x-admin.campo nombre="correo" etiqueta="Correo de Crokis" type="email" :placeholder="'nombre@'.($dominio ?: 'crokis.com')" autocomplete="off"
                   problema="correoDudoso" mensaje="Ese correo no se ve bien. Revisalo." />

    <div role="radiogroup" aria-labelledby="interno-rol-etiqueta" class="flex flex-col gap-2">
        <span id="interno-rol-etiqueta" class="text-[12.5px] font-medium text-tinta">Rol en el panel</span>

        @foreach ($this->roles as $rol)
            <label wire:key="rol-invitado-{{ $rol->clave }}"
                   class="group flex items-start gap-[11px] px-[14px] py-[13px] rounded-[11px] bg-white border-[1.5px] border-borde cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                <input type="radio" name="rol" value="{{ $rol->clave }}" wire:model="rol" class="sr-only">
                <span class="size-[22px] flex-none mt-0.5 rounded-full border-2 border-primario-borde bg-white flex items-center justify-center group-has-[:checked]:border-primario">
                    <span class="size-2 rounded-full group-has-[:checked]:bg-primario"></span>
                </span>
                <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                    <span class="text-[13.5px] font-semibold text-tinta">{{ $rol->nombre }}</span>
                    <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $rol->descripcion }}</span>
                </span>
            </label>
        @endforeach

        @error('rol')
            <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
        @enderror
    </div>

    <div x-cloak x-show="invitaSuperAdmin || fueraDelDominio" class="flex items-start gap-[9px] px-[13px] py-3 rounded-[11px] bg-ambar-suave border border-ambar-borde text-ambar-fuerte">
        <x-icono nombre="alerta" tamano="15" trazo="2" class="mt-px" />
        <span x-show="invitaSuperAdmin" class="flex-1 min-w-0 text-[12px] leading-[1.45] text-pretty">Un super-admin puede crear talleres, cambiar planes y administrar al equipo. Dalo solo a quien de verdad lo necesite.</span>
        <span x-show="! invitaSuperAdmin" class="flex-1 min-w-0 text-[12px] leading-[1.45] text-pretty">Ese correo no es de {{ '@'.$dominio }}. Confirmá que sea alguien del equipo interno.</span>
    </div>

    <x-slot:pie>
        <button type="submit" x-bind:disabled="! correoValido"
                class="flex-1 min-h-[46px] bg-primario text-white border-0 rounded-[9px] text-[14.5px] font-semibold enabled:hover:brightness-[1.08] disabled:bg-primario-borde">Enviar invitación</button>
        <button type="button" wire:click="cerrarModal"
                class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[14px] font-medium hover:border-primario">Cancelar</button>
    </x-slot:pie>
</x-admin.modal>
