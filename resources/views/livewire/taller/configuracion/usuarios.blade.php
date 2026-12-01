{{-- Configuración → Usuarios y roles. Los cambios se aplican al instante, sin modo edición. --}}
@php
    // Colores del diseño según el estado de la persona en el taller: [insignia, avatar].
    $estados = [
        'activo' => ['bg-exito-suave text-exito', 'bg-primario-suave text-primario'],
        'pendiente' => ['bg-ambar-suave text-ambar-fuerte', 'bg-primario-suave text-primario'],
        'desactivado' => ['bg-superficie text-gris', 'bg-superficie text-gris'],
    ];

    // Lo único que se le puede hacer a cada persona desde la lista: [método, etiqueta, color].
    $acciones = [
        'activo' => ['desactivar', 'Desactivar', 'text-coral-fuerte'],
        'pendiente' => ['reenviar', 'Reenviar', 'text-coral-fuerte'],
        'desactivado' => ['reactivar', 'Reactivar', 'text-primario'],
    ];
@endphp

<div class="min-w-0 flex flex-col gap-4">

    @error('equipo')
        <x-configuracion.aviso tipo="error">{{ $message }}</x-configuracion.aviso>
    @enderror

    @if ($aviso)
        <x-configuracion.aviso tipo="exito">{{ $aviso }}</x-configuracion.aviso>
    @endif

    <x-configuracion.tarjeta separacion="gap-[15px]">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex flex-col gap-[3px]">
                <h2 class="m-0 text-[15.5px] font-semibold">Usuarios del taller</h2>
                <span class="text-[12.5px] text-gris">{{ $resumen }}</span>
            </div>
            @if ($puedeGestionar)
                <button type="button" x-on:click="$wire.correo = ''; $wire.rol = @js($rolSugerido); $wire.invitando = true"
                        class="flex items-center justify-center gap-[9px] flex-none min-h-11 w-full lg:w-auto px-[17px] bg-primario text-white rounded-[10px] text-[14px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"></path><path d="M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6M18 8v6M15 11h6"></path></svg>
                    Invitar usuario
                </button>
            @endif
        </div>

        <div class="flex flex-col">
            @foreach ($this->membresias as $membresia)
                @php
                    $persona = $membresia->usuario;
                    $esVos = $persona->id === $yo;
                    $bloqueado = $esVos || $membresia->es_principal || ! $puedeGestionar;
                    [$insignia, $avatar] = $estados[$membresia->estado->value];
                    [$metodo, $etiqueta, $color] = $acciones[$membresia->estado->value];
                @endphp
                <div wire:key="membresia-{{ $membresia->id }}" class="flex flex-wrap items-center gap-3 py-[13px] border-b border-borde-suave last:border-b-0">
                    <span class="size-[38px] flex-none rounded-[11px] flex items-center justify-center text-[13px] font-semibold {{ $avatar }}">{{ $persona->iniciales() }}</span>
                    <div class="flex-1 min-w-[150px] flex flex-col gap-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[14px] font-semibold text-tinta">{{ $persona->nombre }}</span>
                            @if ($esVos)
                                <span class="px-2 py-0.5 rounded-full bg-primario-suave text-[10.5px] font-semibold text-primario">Vos</span>
                            @endif
                        </div>
                        <span class="text-[12.5px] text-gris wrap-anywhere">{{ $persona->correo }}</span>
                    </div>
                    <span class="flex-none inline-flex px-[10px] py-1 rounded-full text-[11.5px] font-semibold whitespace-nowrap {{ $insignia }}">{{ $membresia->estado->etiqueta() }}</span>
                    <select wire:key="rol-{{ $membresia->id }}-{{ $membresia->rol->clave }}-{{ $revision }}" aria-label="Rol de {{ $persona->nombre }}" @disabled($bloqueado)
                            @unless ($bloqueado) wire:change="cambiarRol({{ $membresia->id }}, $event.target.value)" @endunless
                            class="flex-none w-full lg:w-[170px] h-10 box-border px-[10px] text-[13px] border-[1.5px] border-borde rounded-[9px] outline-none focus:border-primario disabled:opacity-70 {{ $bloqueado ? 'bg-superficie-clara text-gris cursor-not-allowed' : 'bg-white text-tinta cursor-pointer' }}">
                        @foreach ($this->roles as $rolDisponible)
                            <option value="{{ $rolDisponible->clave }}" @selected($rolDisponible->id === $membresia->rol_id)>{{ $rolDisponible->nombre }}</option>
                        @endforeach
                    </select>
                    <button type="button" @disabled($bloqueado) @unless ($bloqueado) wire:click="{{ $metodo }}({{ $membresia->id }})" wire:loading.attr="disabled" wire:target="{{ $metodo }}({{ $membresia->id }})" @endunless
                            class="flex-none min-h-10 px-[13px] bg-white border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold whitespace-nowrap hover:border-primario {{ $bloqueado ? 'text-gris-suave' : $color }}">{{ $etiqueta }}</button>
                </div>
            @endforeach
        </div>
    </x-configuracion.tarjeta>

    <x-configuracion.tarjeta separacion="gap-[14px]">
        <div class="flex flex-col gap-[3px]">
            <h2 class="m-0 text-[15.5px] font-semibold">Qué puede hacer cada rol</h2>
            <span class="text-[12.5px] text-gris">Solo el dueño puede cambiar roles y ver facturación</span>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            @foreach ($this->roles as $rolDisponible)
                @php
                    $personas = $conteoPorRol[$rolDisponible->id] ?? 0;
                @endphp
                <div class="min-w-0 flex flex-col gap-2 p-[14px] rounded-xl bg-superficie-clara border border-borde">
                    <div class="flex items-center justify-between gap-[10px]">
                        <span class="text-[14px] font-semibold text-tinta">{{ $rolDisponible->nombre }}</span>
                        <span class="flex-none px-[9px] py-[3px] rounded-full bg-white border border-borde text-[11px] font-semibold text-tinta-suave tabular-nums">{{ $personas === 1 ? '1 usuario' : "{$personas} usuarios" }}</span>
                    </div>
                    <span class="text-[12.5px] leading-normal text-tinta-suave text-pretty">{{ $rolDisponible->descripcion }}</span>
                    @if ($rolDisponible->limite)
                        <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $rolDisponible->limite }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    </x-configuracion.tarjeta>

    <x-configuracion.pie />

    @if ($puedeGestionar)
        <x-configuracion.ventana id="cf-invitar" titulo="Invitar usuario" descripcion="Le llega un correo con un enlace para activar su cuenta en tu taller."
                                 abierta="$wire.invitando" cerrar="$wire.invitando = false">
            {{-- El correo se revisa mientras se escribe; el servidor lo vuelve a validar al enviar. --}}
            <form novalidate class="flex-1 min-h-0 flex flex-col"
                  x-on:submit.prevent="if (listo && ! enviando) { enviando = true; $wire.invitar().finally(() => enviando = false) }"
                  x-data="{
                      enviando: false,
                      get listo() { return /.+@.+\..+/.test($wire.correo) },
                      get malEscrito() { return $wire.correo !== '' && ! this.listo },
                      get rechazado() { return @js($errors->has('correo')) && $wire.correo === @js($correo) },
                  }">
                <div class="flex-1 min-h-0 overflow-auto p-5 flex flex-col gap-4">
                    <div class="flex flex-col gap-[7px]">
                        <label for="cf-inv-correo" class="text-[13px] font-medium text-tinta">Correo del usuario</label>
                        <input id="cf-inv-correo" type="email" wire:model="correo" placeholder="nombre@tutaller.com" autocomplete="off" maxlength="190" autofocus
                               x-bind:aria-invalid="malEscrito || rechazado"
                               x-bind:class="{ 'border-error': malEscrito || rechazado, 'border-borde': ! (malEscrito || rechazado) }"
                               class="w-full h-[46px] box-border px-[13px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $errors->has('correo') ? 'border-error' : 'border-borde' }}">
                        <x-configuracion.error-campo mensaje="Ese correo no se ve bien. Revisalo." x-show="malEscrito" x-cloak />
                        <x-configuracion.error-campo :mensaje="$errors->first('correo')" x-show="rechazado && ! malEscrito" />
                    </div>

                    <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="cf-inv-rol-titulo">
                        <span id="cf-inv-rol-titulo" class="text-[13px] font-medium text-tinta">Rol que le toca</span>
                        <div class="flex flex-col gap-2">
                            @foreach ($this->roles as $rolDisponible)
                                <label class="group/rol relative flex items-start gap-[11px] px-[14px] py-[13px] rounded-[11px] border-[1.5px] bg-white border-borde cursor-pointer hover:border-primario has-[:checked]:bg-primario-suave has-[:checked]:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                                    <input type="radio" name="cf-inv-rol" wire:model="rol" value="{{ $rolDisponible->clave }}" @checked($rolDisponible->clave === $rol) class="sr-only">
                                    <span class="size-[22px] flex-none mt-0.5 rounded-full border-2 border-primario-borde bg-white flex items-center justify-center group-has-[:checked]/rol:border-primario">
                                        <span class="size-2 rounded-full bg-transparent group-has-[:checked]/rol:bg-primario"></span>
                                    </span>
                                    <span class="flex-1 min-w-0 flex flex-col gap-0.5">
                                        <span class="text-[13.5px] font-semibold text-tinta">{{ $rolDisponible->nombre }}</span>
                                        <span class="text-[12px] leading-[1.45] text-gris text-pretty">{{ $rolDisponible->descripcion }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <x-configuracion.error-campo :mensaje="$errors->first('rol')" />
                    </div>
                </div>

                <div class="flex-none flex gap-[10px] px-5 pt-4 pb-5 border-t border-borde">
                    <button type="submit" x-bind:disabled="! listo || enviando"
                            x-bind:class="{ 'bg-primario': listo, 'bg-primario-borde': ! listo }"
                            class="flex-1 min-h-12 text-white rounded-[10px] text-[15px] font-semibold enabled:hover:brightness-[1.08] {{ filter_var($correo, FILTER_VALIDATE_EMAIL) ? 'bg-primario' : 'bg-primario-borde' }}"
                            x-text="enviando ? 'Enviando…' : 'Enviar invitación'">Enviar invitación</button>
                    <button type="button" x-on:click="$wire.invitando = false"
                            class="flex-none min-h-12 px-[18px] bg-white text-gris border-[1.5px] border-borde rounded-[10px] text-[14.5px] font-medium hover:border-primario">Cancelar</button>
                </div>
            </form>
        </x-configuracion.ventana>
    @endif
</div>
