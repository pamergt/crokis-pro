{{--
    Contraseña nueva del diseño: campo con Mostrar/Ocultar y medidor,
    confirmación y lista de reglas. Son tres bloques hermanos que se acomodan
    en la columna del formulario que los contiene.

    Necesita un antecesor con x-data="fortalezaPassword()" (ahí viven
    `password`, `confirmacion` y las reglas, que también usa el botón de enviar).
    Las mismas reglas se validan en el servidor con App\Rules\PasswordSegura.
--}}
@props(['etiqueta'])

@php
    $entrada = 'w-full h-12 box-border pl-[14px] text-[15px] text-tinta bg-white border-[1.5px] rounded-[10px] outline-none '
        .'transition-[border-color,box-shadow] duration-[140ms] ease-out placeholder:text-gris-suave '
        .'focus:border-primario focus:shadow-foco';

    $reglas = [
        'tieneLargo' => 'Al menos 8 caracteres',
        'tieneMayuscula' => 'Una mayúscula',
        'tieneNumero' => 'Un número',
    ];

    $error = $errors->first('password');
@endphp

<div class="contents" x-data="{ visible: false }">
    <div class="flex flex-col gap-[9px]">
        <label for="campo-password" class="text-[13.5px] font-medium text-tinta">{{ $etiqueta }}</label>

        <div class="relative flex items-center">
            <input id="campo-password" name="password" type="password" x-bind:type="visible ? 'text' : 'password'"
                   x-model="password" placeholder="Mínimo 8 caracteres" autocomplete="new-password" required
                   aria-invalid="{{ filled($error) ? 'true' : 'false' }}"
                   aria-describedby="campo-password-fortaleza{{ filled($error) ? ' campo-password-error' : '' }}"
                   class="{{ $entrada }} pr-[84px] {{ filled($error) ? 'border-error' : 'border-borde' }}">
            <button type="button" x-on:click="visible = !visible"
                    x-bind:aria-label="visible ? 'Ocultar contraseña' : 'Mostrar contraseña'" aria-label="Mostrar contraseña"
                    class="absolute right-[6px] h-10 min-w-11 px-[10px] flex items-center justify-center bg-transparent border-0 rounded-lg text-[12.5px] font-semibold text-primario hover:bg-superficie"
                    x-text="visible ? 'Ocultar' : 'Mostrar'">Mostrar</button>
        </div>

        <div class="flex flex-col gap-[7px]">
            <div class="flex gap-[5px]" aria-hidden="true">
                @foreach ([1, 2, 3] as $nivel)
                    <span class="flex-1 h-[5px] rounded-[99px] bg-borde" x-bind:style="{ backgroundColor: puntaje >= {{ $nivel }} ? color : '' }"></span>
                @endforeach
            </div>
            <span id="campo-password-fortaleza" class="text-[12.5px] font-medium text-gris-suave" aria-live="polite"
                  x-text="etiqueta" x-bind:style="{ color: password.length > 0 ? color : '' }">Escribí una contraseña</span>
        </div>

        @if (filled($error))
            <div id="campo-password-error" class="flex items-start gap-[6px]">
                <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                <p class="m-0 text-[13px] leading-[1.4] text-error" role="alert">{{ $error }}</p>
            </div>
        @endif
    </div>

    <div class="flex flex-col gap-[7px]">
        <label for="campo-password-confirmacion" class="text-[13.5px] font-medium text-tinta">Confirmar contraseña</label>
        <input id="campo-password-confirmacion" name="password_confirmation" type="password" x-bind:type="visible ? 'text' : 'password'"
               x-model="confirmacion" placeholder="Escribila otra vez" autocomplete="new-password" required
               aria-invalid="false" x-bind:aria-invalid="noCoinciden ? 'true' : 'false'" aria-describedby="campo-password-confirmacion-error"
               class="{{ $entrada }} pr-[14px] border-borde" x-bind:class="{ 'border-error': noCoinciden, 'border-borde': !noCoinciden }">
        <div id="campo-password-confirmacion-error" class="flex items-start gap-[6px]" x-show="noCoinciden" x-cloak>
            <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <p class="m-0 text-[13px] leading-[1.4] text-error">Las contraseñas no coinciden.</p>
        </div>
    </div>

    <div class="flex flex-col gap-[9px] p-[14px] rounded-xl bg-superficie border border-borde">
        @foreach ($reglas as $regla => $texto)
            <div class="flex items-center gap-[9px]">
                <span class="box-content size-[19px] flex-none rounded-full border-[1.5px] flex items-center justify-center bg-white border-gris-linea text-gris-linea"
                      x-bind:class="{ 'bg-exito border-exito text-white': {{ $regla }}, 'bg-white border-gris-linea text-gris-linea': !{{ $regla }} }">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                </span>
                <span class="text-[13.5px] text-gris font-normal"
                      x-bind:class="{ 'text-tinta font-medium': {{ $regla }}, 'text-gris font-normal': !{{ $regla }} }">{{ $texto }}</span>
            </div>
        @endforeach
    </div>
</div>
