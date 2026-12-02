{{--
    Campo de texto de varias líneas de Configuración: etiqueta, área de texto y su error, con el mismo
    aspecto que `campo`. Sin `editable` queda de solo lectura, con el fondo apagado del diseño.
    <x-admin-configuracion.area id="cf-pago" etiqueta="Instrucciones" wire:model="texto" :maximo="600" :editable="$editando" :error="$errors->first('texto')" />
    `maximo` limita lo que se escribe y, al editar, muestra cuántos caracteres van. `ayuda` es la nota
    chica de abajo. Es texto plano: quien lo muestra después lo escapa y respeta los saltos de línea.
--}}
@props(['id', 'etiqueta', 'maximo', 'editable' => false, 'error' => null, 'ayuda' => null, 'filas' => 5])

<div class="min-w-0 flex flex-col gap-[6px]">
    <div class="flex items-baseline justify-between gap-3">
        <label for="{{ $id }}" class="text-[12.5px] font-medium text-tinta">{{ $etiqueta }}</label>
        @if ($editable)
            {{-- El contador nace cada vez que se entra a editar, así que siempre parte del texto que hay. --}}
            <span x-data="{ largo: 0 }" x-init="largo = document.getElementById('{{ $id }}')?.value.length ?? 0"
                  x-on:input.window="if ($event.target.id === '{{ $id }}') largo = $event.target.value.length"
                  class="flex-none text-[11px] text-gris tabular-nums" aria-hidden="true"><span x-text="largo">0</span> / {{ $maximo }}</span>
        @endif
    </div>
    <textarea id="{{ $id }}" rows="{{ $filas }}" @readonly(! $editable) @if ($editable) maxlength="{{ $maximo }}" @endif
              aria-invalid="{{ filled($error) ? 'true' : 'false' }}" @if (filled($error)) aria-describedby="{{ $id }}-error" @endif
              {{ $attributes->class([
                  'w-full box-border px-3 py-[10px] text-[14px] leading-[1.5] border-[1.5px] rounded-[9px] outline-none placeholder:text-[#757575]',
                  'focus:border-primario focus:shadow-foco',
                  $editable ? 'resize-y text-tinta bg-white' : 'resize-none text-tinta-suave bg-superficie-clara',
                  filled($error) ? 'border-error' : 'border-borde',
              ]) }}></textarea>
    @if (filled($error))
        <span id="{{ $id }}-error" class="flex items-center gap-[6px] text-[11.5px] font-medium text-coral-fuerte">
            <svg class="flex-none" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v4M12 16h.01"></path></svg>
            {{ $error }}
        </span>
    @endif
    @if ($ayuda)
        <span class="text-[11px] leading-[1.45] text-gris text-pretty">{{ $ayuda }}</span>
    @endif
</div>
