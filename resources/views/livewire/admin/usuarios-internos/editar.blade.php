{{-- Modal de edición: nombre, correo y rol de una persona del equipo. `$edicion` viene de UsuariosInternos::edicion(). --}}
<x-admin.modal id="editar-interno" :titulo="'Editar '.$edicion['nombre']"
               :subtitulo="$edicion['esVos'] ? 'Es tu propia cuenta: podés cambiar tus datos, pero no tu rol.' : 'Los cambios se aplican de una en el panel.'"
               enviar="guardarEdicion" cerrar="cerrarModal"
               x-data="formularioInterno()">

    <x-admin.campo nombre="nombre" etiqueta="Nombre completo" placeholder="Ana Ruano" autocomplete="off"
                   problema="nombreDudoso" mensaje="Poné el nombre completo." />

    <x-admin.campo nombre="correo" etiqueta="Correo" type="email" :placeholder="'nombre@'.($dominio ?: 'crokis.com')" autocomplete="off"
                   problema="correoDudoso" mensaje="Ese correo no se ve bien." />

    <div class="flex flex-col gap-[6px]">
        <label for="interno-rol" class="text-[12.5px] font-medium text-tinta">Rol en el panel</label>
        <select id="interno-rol" wire:model="rol" @disabled($edicion['rolBloqueado'])
                class="w-full h-11 px-[11px] text-[14.5px] border-[1.5px] border-borde rounded-[9px] outline-none focus:border-primario focus:shadow-foco {{ $edicion['rolBloqueado'] ? 'bg-superficie-clara text-gris cursor-not-allowed opacity-70' : 'bg-white text-tinta cursor-pointer' }}">
            @foreach ($this->roles as $rol)
                <option value="{{ $rol->clave }}">{{ $rol->nombre }}</option>
            @endforeach
        </select>
        @error('rol')
            <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
        @else
            @unless ($edicion['esVos'])
                <span class="text-[11.5px] leading-[1.45] text-gris text-pretty">Si cambiás su rol, el acceso se ajusta en cuanto recargue el panel.</span>
            @endunless
        @enderror
    </div>

    <x-slot:pie>
        <button type="submit" x-bind:disabled="! (nombreValido && correoValido)"
                class="flex-1 min-h-[46px] bg-primario text-white border-0 rounded-[9px] text-[14.5px] font-semibold enabled:hover:brightness-[1.08] disabled:bg-primario-borde">Guardar cambios</button>
        <button type="button" wire:click="cerrarModal"
                class="flex-none min-h-[46px] px-4 bg-white text-gris border-[1.5px] border-borde rounded-[9px] text-[14px] font-medium hover:border-primario">Cancelar</button>
    </x-slot:pie>
</x-admin.modal>
