{{-- Asistente de alta → Técnicas: una tarjeta por técnica, a un toque cada una. --}}
@php($sinElegir = $errors->has('elegidas'))

<div class="flex-1 min-w-0 min-h-0 flex flex-col">
    <x-onboarding.cuerpo paso="tecnicas">
        @if ($sinElegir)
            <div role="alert" class="flex items-start gap-[10px] px-[14px] py-[13px] rounded-[10px] bg-error-suave border border-error-borde">
                <svg class="flex-none mt-px" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                <p class="m-0 text-[14px] font-medium leading-[1.45] text-error">{{ $errors->first('elegidas') }}</p>
            </div>
        @endif

        <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach ($tecnicas as $clave => $tecnica)
                @php($activa = in_array($clave, $elegidas, true))
                <button type="button" wire:key="tecnica-{{ $clave }}" wire:click="alternar('{{ $clave }}')" aria-pressed="{{ $activa ? 'true' : 'false' }}"
                        class="relative flex flex-col gap-[11px] p-4 border-[1.5px] rounded-xl text-left transition-[border-color,background-color,transform] duration-[140ms] ease-out hover:border-primario hover:-translate-y-px {{ $activa ? 'bg-superficie border-primario' : 'bg-white '.($sinElegir ? 'border-error-borde' : 'border-borde') }}">
                    <span class="size-10 rounded-[10px] flex items-center justify-center {{ $activa ? 'bg-white text-primario' : 'bg-superficie text-gris' }}">
                        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $tecnica['icono'][0] }}"></path><path d="{{ $tecnica['icono'][1] }}"></path></svg>
                    </span>
                    <span class="flex flex-col gap-1">
                        <span class="text-[14px] font-semibold leading-[1.3] {{ $activa ? 'text-primario' : 'text-tinta' }}">{{ $tecnica['etiqueta'] }}</span>
                        <span class="text-[12.5px] leading-[1.45] text-gris text-pretty">{{ $tecnica['descripcion'] }}</span>
                    </span>
                    @if ($activa)
                        <span class="absolute top-3 right-3 size-5 rounded-full bg-primario flex items-center justify-center">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </span>
                    @endif
                </button>
            @endforeach
        </div>
    </x-onboarding.cuerpo>

    <x-onboarding.pie />
</div>
