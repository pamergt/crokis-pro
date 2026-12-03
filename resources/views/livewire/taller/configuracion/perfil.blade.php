{{-- Configuración → Perfil del taller. Solo lectura hasta tocar «Editar». --}}
@php
    $control = $editando ? 'text-tinta bg-white' : 'text-tinta-suave bg-superficie-clara';
    $accion = 'min-h-[38px] px-[14px] bg-white border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold';
@endphp

<div class="min-w-0 flex flex-col gap-4"
      x-on:configuracion-con-errores="setTimeout(() => $el.querySelector('[aria-invalid=true]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    @if ($editando)
        <x-configuracion.avisos-de-edicion :con-errores="$errors->any()" />
    @endif

    <x-configuracion.tarjeta titulo="Identidad del taller">
        <div class="flex flex-wrap items-center gap-[14px]">
            <span class="size-[78px] flex-none rounded-2xl bg-primario-suave flex items-center justify-center overflow-hidden text-[24px] font-bold text-primario">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo del taller" class="size-full object-contain">
                @else
                    {{ $iniciales }}
                @endif
            </span>
            <div class="flex-1 min-w-[180px] flex flex-col gap-[7px]">
                <span class="text-[13px] font-medium text-tinta">Logo del taller</span>
                <span class="text-[12px] leading-[1.45] text-gris text-pretty">PNG, JPG o WebP de hasta 5 MB. Se usa en cotizaciones y órdenes de trabajo.</span>
                @if ($editando)
                    <label class="relative self-start inline-flex items-center cursor-pointer text-primario hover:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario {{ $accion }}">
                        <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only" aria-invalid="{{ $errors->has('logo') ? 'true' : 'false' }}">
                        <span wire:loading.remove wire:target="logo">Cambiar logo</span>
                        <span wire:loading wire:target="logo">Subiendo…</span>
                    </label>
                @else
                    <button type="button" disabled class="self-start text-gris-suave {{ $accion }}">Cambiar logo</button>
                @endif
                <x-configuracion.error-campo :mensaje="$errors->first('logo')" />
            </div>
        </div>

        <x-configuracion.campo id="cf-nombre" etiqueta="Nombre del taller" wire:model="nombre" maxlength="120"
                               :editable="$editando" :error="$errors->first('nombre')" />

        <div class="flex flex-col gap-[7px]">
            <label for="cf-desc" class="text-[13px] font-medium text-tinta">Descripción corta</label>
            <textarea id="cf-desc" wire:model="descripcion" rows="3" maxlength="180" @readonly(! $editando)
                      aria-invalid="{{ $errors->has('descripcion') ? 'true' : 'false' }}"
                      class="w-full box-border px-[13px] py-3 text-[14.5px] leading-normal border-[1.5px] rounded-[10px] outline-none resize-y focus:border-primario focus:shadow-foco {{ $control }} {{ $errors->has('descripcion') ? 'border-error' : 'border-borde' }}"></textarea>
            <span class="text-[12px] text-gris tabular-nums" x-text="$wire.descripcion.length + ' de 180 caracteres'">{{ mb_strlen($descripcion) }} de 180 caracteres</span>
            <x-configuracion.error-campo :mensaje="$errors->first('descripcion')" />
        </div>

        {{-- El color es de datos: la muestra va en `style` porque su valor sale de lo que la persona elige. --}}
        <div class="min-w-0 flex flex-col gap-[7px]" x-data="colorDeMarca($wire.$entangle('colorMarca'), @js($colorDeCrokis))">
            <label for="cf-color" class="text-[13px] font-medium text-tinta">Color de la marca</label>
            <div class="flex flex-wrap items-center gap-[10px]">
                <label class="relative size-[46px] flex-none box-border overflow-hidden rounded-[10px] border-[1.5px] has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario {{ $editando ? 'cursor-pointer border-borde hover:border-primario' : 'border-borde-suave' }}">
                    <span class="absolute inset-0" x-bind:style="{ background: muestra }" style="background:{{ $colorGuardado ?? $colorDeCrokis }}"></span>
                    <input type="color" value="{{ strtolower($colorGuardado ?? $colorDeCrokis) }}" x-bind:value="vigente.toLowerCase()" x-on:input="elegir($event.target.value)" @disabled(! $editando)
                           aria-label="Elegir el color de la marca con el selector" class="absolute inset-0 size-full opacity-0 cursor-pointer disabled:cursor-default">
                </label>
                <input id="cf-color" type="text" x-model="color" @readonly(! $editando) maxlength="7" autocomplete="off" spellcheck="false" placeholder="Color de Crokis"
                       aria-invalid="{{ $errors->has('colorMarca') ? 'true' : 'false' }}" aria-describedby="cf-color-ayuda{{ $errors->has('colorMarca') ? ' cf-color-error' : '' }}"
                       class="w-[150px] h-[46px] box-border px-[13px] text-[15px] tabular-nums uppercase border-[1.5px] rounded-[10px] outline-none placeholder:normal-case placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $control }} {{ $errors->has('colorMarca') ? 'border-error' : 'border-borde' }}">
                @if ($editando)
                    <button type="button" wire:click="usarColorDeCrokis" x-show="color !== ''" x-cloak
                            class="min-h-11 lg:min-h-[38px] text-primario hover:border-primario {{ $accion }}">Usar el color de Crokis</button>
                @endif
            </div>
            <span id="cf-color-ayuda" class="text-[12px] leading-[1.45] text-gris text-pretty">
                @if ($editando)
                    Pinta los botones, enlaces y pestañas activas de tu workspace. Elegilo con el selector o escribilo como #RRGGBB; sin color, se usa el de Crokis.
                @else
                    {{ $colorGuardado !== null ? 'Es el color con que se pinta tu workspace.' : 'Tu workspace usa el color de Crokis.' }}
                @endif
            </span>
            <x-configuracion.error-campo id="cf-color-error" :mensaje="$errors->first('colorMarca')" />
        </div>
    </x-configuracion.tarjeta>

    <x-configuracion.tarjeta titulo="Ubicación y cobertura">
        <x-configuracion.campo id="cf-dir" etiqueta="Dirección del taller" wire:model="direccion" maxlength="255"
                               :editable="$editando" :error="$errors->first('direccion')" />

        {{-- Mapa ilustrativo del diseño: todavía no hay proveedor de mapas conectado. --}}
        <div class="relative h-[172px] lg:h-[212px] box-border rounded-xl border border-[#DCE7E7] bg-[#EEF4F3] overflow-hidden">
            <svg viewBox="0 0 400 200" preserveAspectRatio="xMidYMid slice" class="absolute inset-0 size-full block" aria-hidden="true">
                <rect x="0" y="0" width="400" height="200" fill="#EDF3F2"></rect>
                <path d="M0 62h400M0 138h400M96 0v200M248 0v200M330 0v200" stroke="#FFFFFF" stroke-width="7"></path>
                <path d="M0 100h400M172 0v200" stroke="#FFFFFF" stroke-width="12"></path>
                <rect x="110" y="70" width="48" height="24" fill="#E2EBE9"></rect>
                <rect x="188" y="70" width="46" height="24" fill="#E2EBE9"></rect>
                <rect x="110" y="108" width="48" height="24" fill="#E2EBE9"></rect>
                <rect x="264" y="108" width="52" height="24" fill="#E2EBE9"></rect>
                <circle cx="172" cy="100" r="52" fill="var(--color-primario)" fill-opacity=".1" stroke="var(--color-primario)" stroke-width="1.5" stroke-dasharray="6 5"></circle>
            </svg>
            <span class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-full flex flex-col items-center">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="var(--color-primario)" stroke="#FFFFFF" stroke-width="1.6" class="drop-shadow-[0_3px_6px_rgba(18,51,58,.32)]" aria-hidden="true"><path d="M12 22s7-6.6 7-12a7 7 0 1 0-14 0c0 5.4 7 12 7 12"></path><circle cx="12" cy="10" r="2.6" fill="#FFFFFF" stroke="none"></circle></svg>
            </span>
            <span class="absolute left-3 bottom-3 px-[11px] py-[6px] rounded-full bg-white border border-borde text-[11.5px] font-medium text-tinta-suave tabular-nums">{{ $coordenadas ?? 'Ubicación sin fijar' }}</span>
            <button type="button" disabled title="Disponible cuando se conecte el mapa"
                    class="absolute right-3 bottom-3 min-h-9 px-[13px] bg-white text-gris-suave border-[1.5px] border-borde rounded-[9px] text-[12.5px] font-semibold">Ajustar el pin</button>
        </div>

        <div class="flex flex-col gap-[9px]" role="radiogroup" aria-labelledby="cf-radio-titulo" x-data="{ notas: @js($notasDeRadio) }">
            <span id="cf-radio-titulo" class="text-[13px] font-medium text-tinta">Radio de entrega</span>
            <div class="flex flex-wrap gap-2">
                @foreach ($radios as $clave => $etiqueta)
                    <x-configuracion.pastilla tipo="radio" name="cf-radio" wire:model="radioEntrega" value="{{ $clave }}"
                                              :checked="(string) $clave === $radioEntrega" :disabled="! $editando">{{ $etiqueta }}</x-configuracion.pastilla>
                @endforeach
            </div>
            <span class="text-[12px] leading-[1.45] text-gris text-pretty" x-text="notas[$wire.radioEntrega ?? ''] ?? notas['']">{{ $notasDeRadio[$radioEntrega ?? ''] ?? $notasDeRadio[''] }}</span>
            <x-configuracion.error-campo :mensaje="$errors->first('radioEntrega')" />
        </div>

        <div class="flex flex-col gap-[9px]" role="group" aria-labelledby="cf-zonas-titulo">
            <span id="cf-zonas-titulo" class="text-[13px] font-medium text-tinta">Zonas que cubrís</span>
            <div class="flex flex-wrap gap-2">
                @foreach ($zonasDisponibles as $zona)
                    <x-configuracion.pastilla tipo="checkbox" tamano="zona" wire:model="zonas" value="{{ $zona }}"
                                              :checked="in_array($zona, $zonas, true)" :disabled="! $editando">{{ $zona }}</x-configuracion.pastilla>
                @endforeach
            </div>
            <x-configuracion.error-campo :mensaje="$errors->first('zonas') ?: $errors->first('zonas.*')" />
        </div>
    </x-configuracion.tarjeta>

    <x-configuracion.tarjeta titulo="Contacto y horarios">
        {{-- Los ejemplos solo aparecen al editar: en solo lectura parecerían datos del taller. --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-[14px]">
            <x-configuracion.campo id="cf-tel" etiqueta="Teléfono del taller" wire:model="telefono" inputmode="tel" :placeholder="$editando ? '2245 8890' : null" maxlength="20"
                                   :editable="$editando" :error="$errors->first('telefono')" />
            <x-configuracion.campo id="cf-wa" etiqueta="WhatsApp" wire:model="whatsapp" inputmode="tel" :placeholder="$editando ? '5548 2210' : null" maxlength="20"
                                   :editable="$editando" :error="$errors->first('whatsapp')" />
            <x-configuracion.campo id="cf-correo" etiqueta="Correo de contacto" type="email" wire:model="correo" :placeholder="$editando ? 'hola@tutaller.com' : null" maxlength="190"
                                   :editable="$editando" :error="$errors->first('correo')" />
        </div>

        <div class="flex flex-col gap-2">
            <span class="text-[13px] font-medium text-tinta">Horarios de atención</span>
            @foreach ($dias as $dia => $nombreDia)
                @php
                    $errorDia = $errors->first("horarios.{$dia}.desde") ?: $errors->first("horarios.{$dia}.hasta");
                @endphp
                <div wire:key="horario-{{ $dia }}" class="group/dia flex flex-wrap items-center gap-[10px] px-3 py-[9px] rounded-[10px] border bg-superficie-clara border-borde-suave has-[.dia:checked]:bg-white has-[.dia:checked]:border-borde">
                    <label class="relative w-10 h-[23px] flex-none box-border p-0.5 rounded-full flex justify-start bg-primario-borde cursor-pointer has-[:checked]:bg-primario has-[:checked]:justify-end has-[:disabled]:cursor-not-allowed has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                        <input type="checkbox" class="dia sr-only" wire:model="horarios.{{ $dia }}.abierto" @checked($horarios[$dia]['abierto']) @disabled(! $editando)
                               aria-label="{{ $nombreDia }}: abrir o cerrar este día"
                               x-on:change="if ($event.target.checked && ! $wire.horarios[{{ $dia }}].desde) { $wire.horarios[{{ $dia }}].desde = '08:00'; $wire.horarios[{{ $dia }}].hasta = '17:00' }">
                        <span class="size-[19px] rounded-full bg-white shadow-[0_1px_3px_rgba(18,51,58,.24)]"></span>
                    </label>
                    <span class="flex-none w-[76px] text-[13px] font-medium text-gris group-has-[.dia:checked]/dia:text-tinta">{{ $nombreDia }}</span>
                    <div class="hidden group-has-[.dia:checked]/dia:flex flex-1 min-w-[150px] items-center gap-2">
                        <input type="time" wire:model="horarios.{{ $dia }}.desde" @readonly(! $editando) aria-label="{{ $nombreDia }}: hora de apertura"
                               aria-invalid="{{ $errors->has("horarios.{$dia}.desde") ? 'true' : 'false' }}"
                               class="flex-1 min-w-0 h-10 box-border px-[10px] text-[13.5px] border-[1.5px] rounded-[9px] outline-none tabular-nums focus:border-primario {{ $control }} {{ $errors->has("horarios.{$dia}.desde") ? 'border-error' : 'border-borde' }}">
                        <span class="flex-none text-[12.5px] text-gris">a</span>
                        <input type="time" wire:model="horarios.{{ $dia }}.hasta" @readonly(! $editando) aria-label="{{ $nombreDia }}: hora de cierre"
                               aria-invalid="{{ $errors->has("horarios.{$dia}.hasta") ? 'true' : 'false' }}"
                               class="flex-1 min-w-0 h-10 box-border px-[10px] text-[13.5px] border-[1.5px] rounded-[9px] outline-none tabular-nums focus:border-primario {{ $control }} {{ $errors->has("horarios.{$dia}.hasta") ? 'border-error' : 'border-borde' }}">
                    </div>
                    <span class="flex-1 min-w-[120px] text-[12.5px] text-gris group-has-[.dia:checked]/dia:hidden">Cerrado</span>
                    <x-configuracion.error-campo :mensaje="$errorDia" class="basis-full" />
                </div>
            @endforeach
        </div>
    </x-configuracion.tarjeta>

    <x-configuracion.pie :editando="$editando" :con-errores="$errors->any()" />
</div>
