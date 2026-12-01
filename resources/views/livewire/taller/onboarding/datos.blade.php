{{-- Asistente de alta → Datos del taller. --}}
<div class="flex-1 min-w-0 min-h-0 flex flex-col">
    <form wire:submit="continuar" novalidate class="contents">
        <x-onboarding.cuerpo paso="datos">
            <div class="flex flex-col gap-5">
                <x-onboarding.campo id="ob-nombre" etiqueta="Nombre del taller" tamano="grande" wire:model="nombre" type="text"
                                    placeholder="Mono Branding" maxlength="120" autocomplete="organization"
                                    :error="$errors->first('nombre')" con-icono />

                <div class="flex flex-col gap-[7px]">
                    <x-onboarding.campo id="ob-direccion" etiqueta="Dirección del taller" tamano="grande" wire:model="direccion" type="text"
                                        placeholder="4a calle 8-32, zona 12, Guatemala" maxlength="255" autocomplete="street-address"
                                        :error="$errors->first('direccion')" con-icono />

                    <x-onboarding.mapa />
                    <p class="m-0 text-[12.5px] leading-[1.5] text-gris">Tu ubicación nos sirve para conectarte con clientes cercanos. Arrastrá el pin si quedó corrido.</p>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <x-onboarding.campo id="ob-cobertura" etiqueta="Cobertura de entrega" tamano="grande" select wire:model="cobertura"
                                        :error="$errors->first('cobertura')" con-icono>
                        <option value="">Elegí una opción</option>
                        @foreach ($coberturas as $clave => $etiqueta)
                            <option value="{{ $clave }}">{{ $etiqueta }}</option>
                        @endforeach
                    </x-onboarding.campo>
                    <x-onboarding.campo id="ob-tel" etiqueta="Teléfono de contacto" tamano="grande" wire:model="telefono" type="tel"
                                        inputmode="tel" placeholder="5555 5555" maxlength="20" autocomplete="tel"
                                        :error="$errors->first('telefono')" con-icono />
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="flex flex-col gap-[7px]">
                        <span class="text-[13.5px] font-medium text-tinta">Logo del taller <span class="font-normal text-gris-suave">· opcional</span></span>
                        <label class="relative flex items-center gap-3 px-[14px] py-[13px] bg-white border-[1.5px] border-dashed border-primario-borde rounded-[10px] cursor-pointer text-left transition-[border-color,background-color] duration-[140ms] hover:border-primario hover:bg-superficie has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                            <input type="file" wire:model="logo" accept="image/png,image/jpeg" class="sr-only" aria-label="Subir el logo del taller"
                                   aria-invalid="{{ $errors->has('logo') ? 'true' : 'false' }}">
                            <span class="size-[38px] flex-none rounded-[9px] bg-superficie flex items-center justify-center overflow-hidden">
                                @if ($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="" class="size-full object-contain">
                                @else
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4"></path><path d="m7 9 5-5 5 5"></path><path d="M4 20h16"></path></svg>
                                @endif
                            </span>
                            <span class="min-w-0 flex flex-col gap-0.5">
                                <span class="truncate text-[13.5px] font-semibold text-primario">
                                    <span wire:loading.remove wire:target="logo">{{ $logoEtiqueta }}</span>
                                    <span wire:loading wire:target="logo">Subiendo…</span>
                                </span>
                                <span class="text-[12px] text-gris-suave">PNG o JPG, hasta 5 MB</span>
                            </span>
                        </label>
                        @if ($errors->has('logo'))
                            <p class="m-0 text-[12.5px] leading-[1.4] text-error">{{ $errors->first('logo') }}</p>
                        @endif
                    </div>

                    <x-onboarding.campo id="ob-horario" etiqueta="Horarios de atención" tamano="grande" opcional wire:model="horario" type="text"
                                        placeholder="Lunes a viernes, 8:00 a 17:00" maxlength="190"
                                        :error="$errors->first('horario')" con-icono />
                </div>
            </div>
        </x-onboarding.cuerpo>

        <x-onboarding.pie formulario />
    </form>
</div>
