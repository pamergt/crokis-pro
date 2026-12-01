@php($bloqueado = ! $editando)

<form wire:submit="guardar" novalidate class="min-w-0 flex flex-col gap-4">
    <x-cuenta.aviso-estado :editando="$editando" :con-error="$errors->any()" />

    <section aria-labelledby="mc-datos" class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl">
        <h2 id="mc-datos" class="m-0 text-[15.5px] font-semibold">Datos personales</h2>

        <div class="flex flex-wrap items-center gap-[14px]">
            <span class="size-[78px] flex-none rounded-full bg-primario-suave flex items-center justify-center overflow-hidden text-[26px] font-bold text-primario">
                @if ($fotoUrl)
                    <img src="{{ $fotoUrl }}" alt="Tu foto de perfil" class="size-full object-cover">
                @else
                    {{ $iniciales }}
                @endif
            </span>

            <div class="flex-1 min-w-[180px] flex flex-col gap-[7px]" x-data>
                <span class="text-[13px] font-medium text-tinta">Tu foto</span>
                <span id="mc-foto-ayuda" class="text-[12px] leading-[1.45] text-gris text-pretty">JPG o PNG, mínimo 200×200 px. La ve tu equipo en pedidos y mensajes.</span>

                <div class="flex flex-wrap gap-2">
                    <input type="file" x-ref="archivo" wire:model="foto" accept="image/jpeg,image/png" class="hidden" tabindex="-1" aria-hidden="true" @disabled($bloqueado)>

                    <button type="button" x-on:click="$refs.archivo.click()" aria-describedby="mc-foto-ayuda" @disabled($bloqueado)
                            wire:loading.attr="disabled" wire:target="foto"
                            class="min-h-[38px] px-[14px] bg-white border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold enabled:hover:border-primario {{ $bloqueado ? 'text-gris-suave' : 'text-primario' }}">
                        <span wire:loading.remove wire:target="foto">Subir foto</span>
                        <span wire:loading wire:target="foto">Subiendo…</span>
                    </button>

                    <button type="button" wire:click="quitarFoto" @disabled($bloqueado)
                            class="min-h-[38px] px-[14px] bg-transparent border-0 text-[13px] font-medium {{ $bloqueado ? 'text-gris-suave' : 'text-primario' }}">Quitar</button>
                </div>

                @error('foto')
                    <x-cuenta.error role="alert">{{ $message }}</x-cuenta.error>
                @enderror
            </div>
        </div>

        <div class="grid grid-cols-[1fr] lg:grid-cols-[1fr_1fr] gap-[14px]">
            <x-cuenta.campo id="mc-nombre" modelo="nombre" etiqueta="Nombre completo" placeholder="Paolo López"
                            autocomplete="name" maxlength="120" :bloqueado="$bloqueado" />

            <x-cuenta.campo id="mc-tel" modelo="telefono" etiqueta="Teléfono" type="tel" placeholder="5548 2210"
                            autocomplete="tel-national" inputmode="tel" maxlength="20" :bloqueado="$bloqueado" />

            <x-cuenta.campo id="mc-correo" modelo="correo" etiqueta="Correo" type="email" placeholder="vos@tutaller.com"
                            autocomplete="email" inputmode="email" maxlength="190" :bloqueado="$bloqueado"
                            :ayuda="$correoPorConfirmar
                                ? 'Te enviamos un enlace a '.$correoPorConfirmar.' para confirmarlo. Hasta entonces seguís entrando con este.'
                                : 'Con este correo entrás a Crokis Pro. Si lo cambiás, te mandamos un enlace para confirmarlo.'"
                            class="lg:col-[1/-1]" />
        </div>
    </section>

    <div class="flex flex-wrap items-center gap-[13px] p-[18px] border border-borde rounded-2xl bg-superficie-clara">
        <span class="size-[38px] flex-none rounded-[10px] bg-primario-suave text-primario flex items-center justify-center">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"></rect><path d="M8 11V8a4 4 0 0 1 8 0v3"></path></svg>
        </span>
        <div class="flex-1 min-w-[180px] flex flex-col gap-[3px]">
            <span class="text-[13px] text-gris">Tu rol en {{ $taller }}</span>
            <span class="text-[15px] font-semibold text-tinta">{{ $rol }}</span>
        </div>
        <span class="flex-none max-w-[260px] text-[12.5px] leading-[1.45] text-gris text-pretty">El rol lo cambia un administrador desde Configuración del taller.</span>
    </div>

    <x-cuenta.pie :editando="$editando" :con-error="$errors->any()" />
</form>
