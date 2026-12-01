@php
    $bloqueado = ! $editando;

    // Requisitos del medidor: [propiedad de Alpine que lo cumple, texto].
    $requisitos = [
        ['tieneLargo', 'Al menos 8 caracteres'],
        ['tieneMayuscula', 'Una mayúscula'],
        ['tieneNumero', 'Un número'],
        ['tieneSimbolo', 'Un símbolo'],
    ];
@endphp

<form wire:submit="guardar" novalidate class="min-w-0 flex flex-col gap-4" x-data="{ ver: false }">
    <x-cuenta.aviso-estado :editando="$editando" :con-error="$errors->any()" />

    {{-- `fortalezaPassword` sigue lo que se escribe en los campos enlazados a Livewire. --}}
    <section aria-labelledby="mc-password" class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl"
             x-data="fortalezaPassword()" x-effect="password = $wire.nueva; confirmacion = $wire.confirmacion">
        <div class="flex flex-col gap-[3px]">
            <h2 id="mc-password" class="m-0 text-[15.5px] font-semibold">Cambiar contraseña</h2>
            <p class="m-0 text-[12.5px] text-gris">Se te va a pedir la actual para confirmar el cambio.</p>
        </div>

        <x-cuenta.campo id="mc-actual" modelo="actual" etiqueta="Contraseña actual" type="password" placeholder="••••••••"
                        autocomplete="current-password" :bloqueado="$bloqueado" />

        <div class="grid grid-cols-[1fr] lg:grid-cols-[1fr_1fr] gap-[14px]">
            <x-cuenta.campo id="mc-nueva" modelo="nueva" etiqueta="Nueva contraseña" type="password" placeholder="Mínimo 8 caracteres"
                            autocomplete="new-password" x-bind:type="ver ? 'text' : 'password'" :bloqueado="$bloqueado">
                <x-slot:accion>
                    <button type="button" x-on:click="ver = ! ver" @disabled($bloqueado)
                            aria-label="Mostrar las contraseñas" x-bind:aria-label="ver ? 'Ocultar las contraseñas' : 'Mostrar las contraseñas'"
                            class="relative p-0 bg-transparent border-0 text-[12px] font-semibold before:absolute before:-inset-x-2 before:-inset-y-[13px] {{ $bloqueado ? 'text-gris-suave' : 'text-primario' }}"
                            x-text="ver ? 'Ocultar' : 'Mostrar'">Mostrar</button>
                </x-slot:accion>
            </x-cuenta.campo>

            {{-- La confirmación se revisa mientras se escribe; del servidor solo se muestra el error si quedó vacía. --}}
            <x-cuenta.campo id="mc-conf" modelo="confirmacion" etiqueta="Confirmar contraseña" type="password" placeholder="Repetila"
                            autocomplete="new-password" :bloqueado="$bloqueado" :error="false"
                            x-bind:type="ver ? 'text' : 'password'"
                            x-bind:class="(noCoinciden || ({{ $errors->has('confirmacion') ? 'true' : 'false' }} && confirmacion.length === 0)) && 'border-error!'">
                @error('confirmacion')
                    <x-cuenta.error x-show="confirmacion.length === 0">{{ $message }}</x-cuenta.error>
                @enderror
                <x-cuenta.error x-show="noCoinciden" x-cloak>No coincide con la nueva contraseña.</x-cuenta.error>
                <span x-show="coinciden && tieneLargo" x-cloak class="flex items-center gap-[6px] text-[12px] font-medium text-exito">
                    <svg class="flex-none" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    Las dos coinciden
                </span>
            </x-cuenta.campo>
        </div>

        <div class="flex flex-col gap-[9px]" x-data="nivelDeFortaleza">
            <div class="flex items-center justify-between gap-[10px]">
                <span class="text-[12.5px] text-gris">Fortaleza</span>
                <span class="text-[12.5px] font-semibold text-gris" aria-live="polite" x-text="nombreDelNivel"
                      x-bind:class="{ coral: 'text-coral-fuerte!', ambar: 'text-ambar-fuerte!', exito: 'text-exito!' }[tono]">Escribí una contraseña</span>
            </div>

            <div class="flex gap-[6px]" aria-hidden="true">
                @foreach (range(1, 4) as $barra)
                    <span class="flex-1 h-[6px] rounded-[99px] bg-[#E7EFEF]"
                          x-bind:class="nivel >= {{ $barra }} && { coral: 'bg-coral!', ambar: 'bg-ambar!', exito: 'bg-exito!' }[tono]"></span>
                @endforeach
            </div>

            <ul class="m-0 p-0 list-none grid grid-cols-[1fr] lg:grid-cols-[1fr_1fr] gap-[7px]">
                @foreach ($requisitos as [$cumple, $texto])
                    <li class="flex items-center gap-2">
                        <span class="size-[17px] flex-none rounded-full flex items-center justify-center bg-[#F0F5F5] text-gris-suave"
                              x-bind:class="{{ $cumple }} && 'bg-exito-suave! text-exito!'">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 12h12" x-bind:d="{{ $cumple }} ? 'M20 6 9 17l-5-5' : 'M6 12h12'"></path>
                            </svg>
                        </span>
                        <span class="text-[12.5px] text-gris" x-bind:class="{{ $cumple }} && 'text-tinta!'">{{ $texto }}</span>
                        <span class="sr-only" x-text="{{ $cumple }} ? '(cumplido)' : '(falta)'">(falta)</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <x-cuenta.pie :editando="$editando" :con-error="$errors->any()" />
</form>
