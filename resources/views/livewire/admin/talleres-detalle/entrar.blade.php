{{--
    Modal «Entrar como este taller»: explica qué pasa, pide el motivo y registra la entrada.
    `$quienEntra` es quien del equipo de Crokis la hace (ver TalleresDetalle::render()).
--}}
<x-admin-talleres.modal id="entrar-como" icono="ojo" tono="noche" :titulo="'Entrar como '.$ficha->nombre"
                        subtitulo="Vas a ver su workspace tal como lo ve su equipo, para dar soporte." enviar="entrarComo" cerrar="cerrarModal">
    <div class="flex items-start gap-[10px] p-[13px] rounded-[11px] bg-ambar-suave border-[1.5px] border-ambar-borde text-ambar-fuerte">
        <x-icono nombre="alerta" tamano="16" trazo="2" class="mt-px" />
        <span class="flex-1 min-w-0 text-[12.5px] leading-[1.5] text-pretty">Esta acción queda registrada con tu nombre, la fecha y el taller. El dueño puede verla en el registro de su cuenta.</span>
    </div>

    <dl class="m-0 flex flex-col gap-2 p-[13px] rounded-[11px] bg-superficie-clara border border-borde">
        @foreach ([
            'Taller' => $ficha->nombre,
            'Entra como' => ($ficha->dueno ?? 'Sin dueño activo').' (Dueño / Admin)',
            'Queda registrado como' => $quienEntra['nombre'].' · '.$quienEntra['rol'],
        ] as $etiqueta => $valor)
            <div class="flex items-baseline justify-between gap-[10px]">
                <dt class="text-[12px] text-gris">{{ $etiqueta }}</dt>
                <dd class="m-0 text-[12.5px] font-semibold text-tinta text-right [overflow-wrap:anywhere]">{{ $valor }}</dd>
            </div>
        @endforeach
    </dl>

    <x-admin-talleres.campo nombre="motivo" etiqueta="Motivo de la entrada" tipo="textarea" maxlength="200" autocomplete="off"
                            placeholder="Por ejemplo: ticket #482 sobre la bordadora" ayuda="Contá en pocas palabras por qué entrás. Lo ve el dueño." />

    @foreach (['taller', 'impersonacion'] as $campo)
        @error($campo)
            <x-admin.error-de-campo>{{ $message }}</x-admin.error-de-campo>
        @enderror
    @endforeach

    <x-slot:pie>
        <x-admin-talleres.modal-boton tono="noche">Entrar y registrar</x-admin-talleres.modal-boton>
        <x-admin-talleres.modal-cancelar cerrar="cerrarModal" />
    </x-slot:pie>
</x-admin-talleres.modal>
