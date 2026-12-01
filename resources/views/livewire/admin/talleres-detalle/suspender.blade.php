{{-- Modal «Suspender taller»: pide el motivo, que queda en la bitácora y en la ficha. --}}
<x-admin-talleres.modal id="suspender-taller" icono="pausa" tono="peligro" :titulo="'Suspender '.$ficha->nombre"
                        subtitulo="Su equipo no va a poder entrar hasta que lo reactivés." enviar="suspender" cerrar="cerrarModal">
    <x-admin-talleres.campo nombre="motivo" etiqueta="Motivo de la suspensión" tipo="textarea" maxlength="255" autocomplete="off"
                            placeholder="Por ejemplo: 9 días sin activar la cuenta" ayuda="Queda en la bitácora junto a tu nombre y se ve en la ficha del taller." />

    @error('estado')
        <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
    @enderror

    <div class="flex items-start gap-[10px] p-[13px] rounded-[11px] bg-ambar-suave border-[1.5px] border-ambar-borde text-ambar-fuerte">
        <x-icono nombre="alerta" tamano="16" trazo="2" class="mt-px" />
        <span class="flex-1 min-w-0 text-[12.5px] leading-[1.5] text-pretty">Se conservan sus datos. Al reactivarlo vuelve al estado en que estaba.</span>
    </div>

    <x-slot:pie>
        <x-admin-talleres.modal-boton tono="peligro">Suspender taller</x-admin-talleres.modal-boton>
        <x-admin-talleres.modal-cancelar cerrar="cerrarModal" />
    </x-slot:pie>
</x-admin-talleres.modal>
