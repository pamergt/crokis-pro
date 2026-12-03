{{--
    «¿No resolviste tu duda?» y el panel «Escribir a soporte» (cajón lateral). El panel
    existe en el HTML solo mientras `$abierto`. El tema y el botón se manejan con Alpine
    sobre las propiedades del componente (`$wire`), sin ir al servidor en cada toque;
    el servidor valida todo al enviar.
--}}
<div>
    <div class="flex flex-wrap items-center gap-[14px] p-[18px] rounded-2xl bg-primario-suave border border-primario-linea">
        <div class="flex-1 min-w-[200px] flex flex-col gap-1">
            <p class="m-0 text-[15px] font-semibold text-tinta">¿No resolviste tu duda?</p>
            <p class="m-0 text-[13px] leading-[1.5] text-primario-fuerte text-pretty">Escribinos y te respondemos de lunes a viernes, de 8:00 AM a 6:00 PM. Contamos tu caso una vez y lo seguimos hasta resolverlo.</p>
        </div>
        <button type="button" wire:click="abrir"
                class="flex items-center justify-center gap-[9px] min-h-12 flex-none w-full lg:w-auto px-5 bg-primario text-white border-0 rounded-[10px] text-[14.5px] font-semibold shadow-boton hover:brightness-[1.08] transition-[filter] duration-[140ms] ease-out">
            <x-icono nombre="chat" tamano="17" trazo="2" />
            Escribir a soporte
        </button>
    </div>

    @if ($abierto)
        <x-ayuda.panel titulo="Escribir a soporte" :subtitulo="$taller?->nombre.' · '.$usuario->nombre" enviar="enviar" cerrar="cerrar">
            <div class="flex flex-col gap-[9px]">
                <span id="ay-tema" class="text-[13px] font-semibold text-tinta">¿Sobre qué es?</span>
                <div class="flex flex-wrap gap-2" role="group" aria-labelledby="ay-tema">
                    @foreach ($temas as $opcion)
                        <button type="button" x-on:click="$wire.tema = '{{ $opcion->value }}'"
                                x-bind:aria-pressed="$wire.tema === '{{ $opcion->value }}'"
                                x-bind:class="$wire.tema === '{{ $opcion->value }}' ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal'"
                                class="min-h-10 px-[14px] border-[1.5px] rounded-full text-[13px] hover:border-primario">{{ $opcion->etiqueta() }}</button>
                    @endforeach
                </div>
                @error('tema')
                    <x-ayuda.error>{{ $message }}</x-ayuda.error>
                @enderror
            </div>

            <div class="flex flex-col gap-[7px]">
                <label for="ay-asunto" class="text-[13px] font-medium text-tinta">Asunto</label>
                <input id="ay-asunto" type="text" wire:model="asunto" autocomplete="off" placeholder="No me deja cambiar la escala de precios"
                       @error('asunto') aria-invalid="true" aria-describedby="ay-asunto-error" @enderror
                       @class([
                           'w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none',
                           'transition-[border-color,box-shadow] duration-[140ms] ease-out placeholder:text-[#757575] focus:border-primario focus:shadow-foco',
                           'border-error' => $errors->has('asunto'),
                           'border-borde' => ! $errors->has('asunto'),
                       ])>
                @error('asunto')
                    <x-ayuda.error id="ay-asunto-error">{{ $message }}</x-ayuda.error>
                @enderror
            </div>

            <div class="flex flex-col gap-[7px]">
                <label for="ay-detalle" class="text-[13px] font-medium text-tinta">Contanos qué pasó</label>
                <textarea id="ay-detalle" wire:model="detalle" placeholder="Qué estabas haciendo, qué esperabas que pasara y qué pasó en su lugar."
                          @error('detalle') aria-invalid="true" aria-describedby="ay-detalle-error" @enderror
                          @class([
                              'w-full min-h-[130px] box-border px-[13px] py-3 text-[14.5px] leading-[1.55] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none resize-y',
                              'transition-[border-color,box-shadow] duration-[140ms] ease-out placeholder:text-[#757575] focus:border-primario focus:shadow-foco',
                              'border-error' => $errors->has('detalle'),
                              'border-borde' => ! $errors->has('detalle'),
                          ])></textarea>
                @error('detalle')
                    <x-ayuda.error id="ay-detalle-error">{{ $message }}</x-ayuda.error>
                @enderror
            </div>

            <div class="flex items-start gap-[10px] px-[13px] py-3 rounded-[11px] bg-superficie border border-borde">
                <svg class="flex-none mt-px" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v5M12 8h.01"></path></svg>
                <p class="m-0 flex-1 min-w-0 text-[12.5px] leading-[1.5] text-tinta-suave text-pretty">Mandamos con tu mensaje el taller, tu usuario y la pantalla en que estabas, para no pedirte esos datos después.</p>
            </div>

            @error('limite')
                <x-alerta tipo="error">{{ $message }}</x-alerta>
            @enderror

            @if ($enviado)
                <div role="status" class="flex items-start gap-[10px] px-[14px] py-[13px] rounded-[11px] bg-exito-suave border border-exito-borde">
                    <svg class="flex-none mt-px" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#1F7A50" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    <p class="m-0 flex-1 min-w-0 text-[12.5px] leading-[1.5] text-exito-fuerte text-pretty">Listo, ya lo recibimos. Te contestamos al correo de tu cuenta.</p>
                </div>
            @endif

            <x-slot:pie>
                <button type="submit" x-bind:disabled="$wire.enviado || $wire.asunto.trim() === ''"
                        class="flex-1 min-h-12 bg-primario text-white border-0 rounded-[10px] text-[15px] font-semibold hover:brightness-[1.08] disabled:bg-primario-borde disabled:text-tinta-suave disabled:hover:brightness-100">
                    @if ($enviado)
                        Mensaje enviado
                    @else
                        <span wire:loading.remove wire:target="enviar">Enviar a soporte</span>
                        <span wire:loading wire:target="enviar">Enviando…</span>
                    @endif
                </button>
                <button type="button" wire:click="cerrar"
                        class="flex-none min-h-12 px-4 bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[13.5px] font-medium hover:border-primario">Cerrar</button>
            </x-slot:pie>
        </x-ayuda.panel>
    @endif
</div>
