{{--
    Campo de texto del panel «Envío»: etiqueta, input de 46 px, ayuda y error.
    `modelo` es la propiedad del componente; con `vivo` se envía al salir del
    campo (cuando lo de abajo depende de lo escrito, como el mensaje al cliente).

    <x-entregas.campo id="env-guia" modelo="guia" etiqueta="Número de guía" placeholder="CE-884120" ayuda="…" vivo />
--}}
@props(['id', 'modelo', 'etiqueta', 'placeholder' => null, 'ayuda' => null, 'vivo' => false, 'bloqueado' => false, 'inputmode' => null, 'largo' => 255])

@php
    $mensaje = $errors->first($modelo);
    $conError = filled($mensaje);
@endphp

<div class="flex flex-col gap-[7px]">
    <label for="{{ $id }}" class="text-[13px] font-medium text-tinta">{{ $etiqueta }}</label>

    <input id="{{ $id }}" type="text" @if ($vivo) wire:model.live.blur="{{ $modelo }}" @else wire:model="{{ $modelo }}" @endif
           placeholder="{{ $placeholder }}" maxlength="{{ $largo }}" autocomplete="off" @if ($inputmode) inputmode="{{ $inputmode }}" @endif
           @disabled($bloqueado)
           aria-invalid="{{ $conError ? 'true' : 'false' }}"
           @if ($conError) aria-describedby="{{ $id }}-error" @elseif ($ayuda) aria-describedby="{{ $id }}-ayuda" @endif
           class="w-full h-[46px] box-border px-[13px] text-[15px] tabular-nums outline-none border-[1.5px] rounded-[10px] placeholder:text-[#757575] focus:border-primario focus:shadow-foco {{ $bloqueado ? 'bg-superficie-clara text-tinta-suave' : 'bg-white text-tinta' }} {{ $conError ? 'border-error' : 'border-borde' }}">

    @if ($conError)
        <div id="{{ $id }}-error" class="flex items-start gap-[6px]">
            <svg class="flex-none mt-px" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $mensaje }}</p>
        </div>
    @elseif ($ayuda)
        <span id="{{ $id }}-ayuda" class="text-[12px] leading-[1.45] text-gris">{{ $ayuda }}</span>
    @endif
</div>
