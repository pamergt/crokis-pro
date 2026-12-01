{{--
    Configuración → General. Solo lectura hasta tocar «Editar». El buscador vive
    en la topbar del shell y avisa con `shell-buscar`: deja a la vista los
    ajustes que nombran lo buscado.
--}}
<div class="min-w-0 flex flex-col gap-3" x-data x-on:shell-buscar.window="$wire.$set('busqueda', $event.detail.texto)"
     x-on:configuracion-con-errores="setTimeout(() => $el.querySelector('[aria-invalid=true]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    @if ($editando)
        <x-admin-configuracion.avisos-de-edicion :con-errores="$errors->any()" />
    @endif

    <x-admin-configuracion.tarjeta titulo="Datos de Crokis">
        @if ($visibles['logo'])
            <div class="flex flex-wrap items-center gap-[13px]">
                <span class="size-[60px] flex-none overflow-hidden rounded-[13px] bg-primario-noche flex items-center justify-center text-[15px] font-bold tracking-[-.02em] text-white">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="Logo de la plataforma" class="size-full object-contain">
                    @else
                        ck
                    @endif
                </span>
                <div class="flex-1 min-w-[170px] flex flex-col gap-[5px]">
                    <span class="text-[12.5px] font-medium text-tinta">Logo de la plataforma</span>
                    <span class="text-[11.5px] leading-[1.45] text-gris text-pretty">Se usa en los correos del sistema y en el panel de los talleres.</span>
                    @if ($editando)
                        <label class="relative self-start flex items-center min-h-[44px] lg:min-h-[34px] px-3 bg-white text-primario border-[1.5px] border-borde rounded-lg cursor-pointer text-[12px] font-semibold hover:border-primario has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                            <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only" aria-invalid="{{ $errors->has('logo') ? 'true' : 'false' }}">
                            <span wire:loading.remove wire:target="logo">Cambiar logo</span>
                            <span wire:loading wire:target="logo">Subiendo…</span>
                        </label>
                    @else
                        <x-admin-configuracion.accion class="self-start">Cambiar logo</x-admin-configuracion.accion>
                    @endif
                    @error('logo')
                        <span class="flex items-center gap-[6px] text-[11.5px] font-medium text-coral-fuerte">{{ $message }}</span>
                    @enderror
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            @if ($visibles['nombre'])
                <x-admin-configuracion.campo id="cf-nombre" etiqueta="Nombre de la plataforma" wire:model="nombre" placeholder="Crokis" autocomplete="off" :editable="$editando" :error="$errors->first('nombre')" />
            @endif
            @if ($visibles['telefono'])
                <x-admin-configuracion.campo id="cf-tel" etiqueta="Teléfono de soporte" wire:model="telefono" type="tel" placeholder="2245 8890" autocomplete="off" :editable="$editando" :error="$errors->first('telefono')" />
            @endif
            @if ($visibles['correoGeneral'])
                <x-admin-configuracion.campo id="cf-correo" etiqueta="Correo general" wire:model="correoGeneral" type="email" placeholder="hola@crokis.com" autocomplete="off" :editable="$editando" :error="$errors->first('correoGeneral')" />
            @endif
            @if ($visibles['correoSoporte'])
                <x-admin-configuracion.campo id="cf-soporte" etiqueta="Correo de soporte" wire:model="correoSoporte" type="email" placeholder="soporte@crokis.com" autocomplete="off" :editable="$editando" :error="$errors->first('correoSoporte')"
                                             ayuda="Es el que ven los talleres en su pantalla de Ayuda y al pie de los correos." />
            @endif
        </div>

        @if (! in_array(true, $visibles, true))
            <x-admin-configuracion.sin-resultados titulo="Ningún ajuste coincide" class="border-0 py-4" />
        @endif
    </x-admin-configuracion.tarjeta>

    <x-admin-configuracion.pie :editando="$editando" :puede-gestionar="$puedeGestionar" :talleres="$talleres" />
</div>
