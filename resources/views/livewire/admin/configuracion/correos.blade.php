{{--
    Configuración → Correos del sistema: remitente y plantillas de los correos
    automáticos. Solo lectura hasta tocar «Editar». El buscador vive en la
    topbar del shell y avisa con `shell-buscar`.
--}}
<div class="min-w-0 flex flex-col gap-3" x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)"
     x-on:configuracion-con-errores="setTimeout(() => $el.querySelector('[aria-invalid=true]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    @if ($editando)
        <x-admin-configuracion.avisos-de-edicion :con-errores="$errors->any()" />
    @endif

    <x-admin-configuracion.tarjeta titulo="Remitente">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <x-admin-configuracion.campo id="cf-rem-nombre" etiqueta="Nombre del remitente" wire:model="remitenteNombre" autocomplete="off" :editable="$editando" :error="$errors->first('remitenteNombre')" />
            <x-admin-configuracion.campo id="cf-rem-correo" etiqueta="Correo del remitente" wire:model="remitenteCorreo" type="email" autocomplete="off" :editable="$editando" :error="$errors->first('remitenteCorreo')" />
        </div>
        <div class="flex items-start gap-[9px] px-3 py-[11px] rounded-[10px] bg-superficie-clara border border-borde">
            <x-icono nombre="sobre" tamano="15" trazo="2" class="mt-px text-primario" />
            <span class="flex-1 min-w-0 text-[11.5px] leading-[1.45] text-tinta-suave text-pretty">Todos los correos salen como "{{ $remitenteNombre }} &lt;{{ $remitenteCorreo }}&gt;". Las respuestas de los talleres llegan a {{ $correoSoporte }}.</span>
        </div>
    </x-admin-configuracion.tarjeta>

    <x-admin-configuracion.tarjeta separacion="gap-[11px]" x-data="{ abierta: '{{ $primera }}' }">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="m-0 text-[14px] font-semibold">Correos automáticos</h2>
            <span class="text-[11.5px] text-gris">{{ $activos }} de {{ $total }} activos</span>
        </div>

        <div class="flex flex-col gap-2">
            @foreach ($plantillasMostradas as $plantilla)
                @php
                    $borrador = $plantillas[$plantilla->clave];
                    $apagado = ! $borrador['activo'];
                    $tono = $apagado ? 'apagado' : ($plantilla->critico ? 'critico' : 'activo');
                    $tonos = [
                        'apagado' => ['bg-superficie text-gris', 'bg-superficie text-tinta-suave'],
                        'critico' => ['bg-primario-suave text-primario', 'bg-primario-suave text-primario'],
                        'activo' => ['bg-exito-suave text-exito', 'bg-exito-suave text-exito'],
                    ][$tono];
                    $chip = ['apagado' => 'Apagado', 'critico' => 'Crítico', 'activo' => 'Activo'][$tono];
                    $idAsunto = 'cf-as-'.$plantilla->clave;
                    $idCuerpo = 'cf-cu-'.$plantilla->clave;
                @endphp

                <div wire:key="correo-{{ $plantilla->clave }}"
                     x-bind:data-abierto="abierta === '{{ $plantilla->clave }}'"
                     class="flex flex-col rounded-[11px] border-[1.5px] border-borde data-[abierto=true]:border-primario-linea overflow-hidden {{ $apagado ? 'bg-[#FBFDFD]' : 'bg-white' }}">
                    <button type="button" x-on:click="abierta = abierta === '{{ $plantilla->clave }}' ? '' : '{{ $plantilla->clave }}'"
                            x-bind:aria-expanded="abierta === '{{ $plantilla->clave }}'" aria-controls="correo-{{ $plantilla->clave }}"
                            class="w-full flex flex-wrap items-center gap-[10px] p-3 min-h-[44px] bg-transparent border-0 text-left cursor-pointer">
                        <span class="size-[30px] flex-none rounded-lg flex items-center justify-center {{ $tonos[0] }}">
                            <x-icono nombre="sobre" tamano="15" trazo="2" />
                        </span>
                        <span class="flex-1 min-w-[150px] flex flex-col gap-px">
                            <span class="text-[13px] font-semibold text-tinta">{{ $plantilla->nombre }}</span>
                            <span class="text-[11.5px] text-gris [overflow-wrap:anywhere]">{{ $borrador['asunto'] }}</span>
                        </span>
                        <span class="flex-none px-2 py-[3px] rounded-full text-[10.5px] font-semibold whitespace-nowrap {{ $tonos[1] }}">{{ $chip }}</span>
                        <span class="flex-none text-[11px] text-gris tabular-nums whitespace-nowrap">{{ $envios[$plantilla->id] ?? 0 }} este mes</span>
                        <svg class="flex-none text-gris-suave transition-transform" x-bind:class="abierta === '{{ $plantilla->clave }}' ? 'rotate-180' : ''" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </button>

                    <div id="correo-{{ $plantilla->clave }}" x-cloak x-show="abierta === '{{ $plantilla->clave }}'" class="flex flex-col gap-[11px] px-3 pb-[13px]">
                        @php
                            $errorAsunto = $errors->first("plantillas.{$plantilla->clave}.asunto");
                            $errorCuerpo = $errors->first("plantillas.{$plantilla->clave}.cuerpo");
                            $control = $editando ? 'text-tinta bg-white' : 'text-tinta-suave bg-superficie-clara';
                        @endphp

                        <div class="flex flex-col gap-[6px]">
                            <label for="{{ $idAsunto }}" class="text-[12px] font-medium text-tinta">Asunto</label>
                            <input id="{{ $idAsunto }}" type="text" wire:model="plantillas.{{ $plantilla->clave }}.asunto" @readonly(! $editando) autocomplete="off"
                                   aria-invalid="{{ filled($errorAsunto) ? 'true' : 'false' }}" @if (filled($errorAsunto)) aria-describedby="{{ $idAsunto }}-error" @endif
                                   class="w-full h-10 box-border px-[11px] text-[13.5px] border-[1.5px] rounded-[9px] outline-none focus:border-primario focus:shadow-foco {{ $control }} {{ filled($errorAsunto) ? 'border-error' : 'border-borde' }}">
                            @if (filled($errorAsunto))
                                <span id="{{ $idAsunto }}-error" class="text-[11.5px] font-medium text-coral-fuerte">{{ $errorAsunto }}</span>
                            @endif
                        </div>

                        <div class="flex flex-col gap-[6px]">
                            <label for="{{ $idCuerpo }}" class="text-[12px] font-medium text-tinta">Texto del correo</label>
                            <textarea id="{{ $idCuerpo }}" wire:model="plantillas.{{ $plantilla->clave }}.cuerpo" @readonly(! $editando) rows="4"
                                      aria-invalid="{{ filled($errorCuerpo) ? 'true' : 'false' }}" @if (filled($errorCuerpo)) aria-describedby="{{ $idCuerpo }}-error" @endif
                                      class="w-full box-border px-[11px] py-[10px] text-[13px] leading-[1.55] border-[1.5px] rounded-[9px] outline-none resize-y focus:border-primario focus:shadow-foco {{ $control }} {{ filled($errorCuerpo) ? 'border-error' : 'border-borde' }}"></textarea>
                            @if (filled($errorCuerpo))
                                <span id="{{ $idCuerpo }}-error" class="text-[11.5px] font-medium text-coral-fuerte">{{ $errorCuerpo }}</span>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-[7px]">
                            <span class="text-[11px] text-gris">Variables:</span>
                            @foreach ($plantilla->variables as $variable)
                                <span class="px-2 py-[3px] rounded-[7px] bg-superficie border border-borde text-[10.5px] font-semibold text-primario">{{ $variable }}</span>
                            @endforeach
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-[9px] pt-[10px] border-t border-borde-suave">
                            <span class="flex-1 min-w-[150px] text-[11px] leading-[1.45] text-gris text-pretty">{{ $plantilla->critico ? ($plantilla->nota ?? 'No se puede apagar: es parte del acceso a la cuenta.') : $plantilla->nota }}</span>
                            <div class="flex flex-wrap gap-2">
                                <x-admin-configuracion.accion wire:click="enviarPrueba('{{ $plantilla->clave }}')" wire:loading.attr="disabled" wire:target="enviarPrueba('{{ $plantilla->clave }}')" :habilitado="$editando">Enviar prueba</x-admin-configuracion.accion>
                                @unless ($plantilla->critico)
                                    <x-admin-configuracion.accion wire:click="alternar('{{ $plantilla->clave }}')" :habilitado="$editando" :tono="$apagado ? 'primario' : 'peligro'">{{ $apagado ? 'Volver a activar' : 'Apagar este correo' }}</x-admin-configuracion.accion>
                                @endunless
                            </div>
                        </div>

                        @if ($pruebaDe === $plantilla->clave)
                            <span role="status" class="text-[11.5px] font-medium text-exito-fuerte">Te mandamos una prueba a {{ $pruebaA }}.</span>
                        @endif
                        @if ($avisoDePrueba && $editando)
                            <span role="alert" class="text-[11.5px] font-medium text-coral-fuerte">{{ $avisoDePrueba }}</span>
                        @endif
                    </div>
                </div>
            @endforeach

            @if ($plantillasMostradas->isEmpty())
                <x-admin-configuracion.sin-resultados titulo="Ningún correo coincide" />
            @endif
        </div>
    </x-admin-configuracion.tarjeta>

    <x-admin-configuracion.pie :editando="$editando" :puede-gestionar="$puedeGestionar" :talleres="$talleres" />
</div>
