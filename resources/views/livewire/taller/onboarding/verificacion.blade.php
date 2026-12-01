{{-- Asistente de alta → Verificación (opcional): el documento del negocio, al disco privado. --}}
<div class="flex-1 min-w-0 min-h-0 flex flex-col">
    <x-onboarding.cuerpo paso="verificacion">
        <div class="flex flex-col gap-4">
            @if ($documento !== null)
                <div class="flex items-center gap-[13px] px-4 py-[15px] border border-exito-borde bg-[#F5FBF8] rounded-xl">
                    <span class="size-[38px] flex-none rounded-[9px] bg-exito-suave flex items-center justify-center">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#2E9E6B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"></path><path d="M14 3v5h5"></path></svg>
                    </span>
                    <div class="flex-1 min-w-0 flex flex-col gap-0.5">
                        <span class="truncate text-[14px] font-medium text-tinta">{{ $documento['nombre'] }}</span>
                        <span class="text-[12.5px] text-gris">{{ $documento['tamano'] !== '' ? $documento['tamano'].' · ' : '' }}{{ $documento['estado'] }}</span>
                    </div>
                    @if ($documento['quitable'])
                        <button type="button" wire:click="quitar" aria-label="Quitar archivo"
                                class="size-11 lg:size-9 flex-none flex items-center justify-center bg-white border border-borde rounded-[9px] text-gris hover:border-error hover:text-error">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        </button>
                    @endif
                </div>
            @else
                {{-- Un archivo de más de 10 MB no llega a subirse: se avisa en el acto. --}}
                <div class="flex flex-col gap-4"
                     x-data="{ arrastrando: false, muyGrande: false, revisar(archivos) { this.muyGrande = archivos.length > 0 && archivos[0].size > {{ \App\Services\Taller\Onboarding\VerificacionDelAsistente::MAXIMO_EN_KB * 1024 }}; return ! this.muyGrande; } }">
                    <label x-on:dragover.prevent="arrastrando = true" x-on:dragleave.prevent="arrastrando = false"
                           x-on:drop.prevent="arrastrando = false; if ($event.dataTransfer.files.length) { $refs.archivo.files = $event.dataTransfer.files; $refs.archivo.dispatchEvent(new Event('change', { bubbles: true })) }"
                           x-bind:class="{ 'border-primario! bg-superficie-clara': arrastrando, 'border-error!': muyGrande }"
                           class="relative flex flex-col items-center gap-[9px] px-5 py-8 bg-white border-[1.5px] border-dashed {{ $errors->has('documento') ? 'border-error' : 'border-primario-borde' }} rounded-[14px] cursor-pointer transition-[border-color,background-color] duration-[140ms] hover:border-primario hover:bg-superficie-clara has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-primario">
                        <input type="file" x-ref="archivo" wire:model="documento" accept="application/pdf,image/png,image/jpeg" class="sr-only"
                               x-on:change.capture="if (! revisar($event.target.files)) { $event.stopImmediatePropagation(); $event.target.value = '' }"
                               aria-label="Subir la patente de comercio o el RTU" aria-invalid="{{ $errors->has('documento') ? 'true' : 'false' }}">
                        <span class="size-[46px] rounded-full bg-superficie flex items-center justify-center">
                            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4"></path><path d="m7 9 5-5 5 5"></path><path d="M4 20h16"></path></svg>
                        </span>
                        <span class="text-[14.5px] font-semibold text-primario">
                            <span wire:loading.remove wire:target="documento">Subí tu patente de comercio o RTU</span>
                            <span wire:loading wire:target="documento">Subiendo…</span>
                        </span>
                        <span class="text-[13px] text-gris text-center">Arrastrá el archivo acá o tocá para buscarlo. PDF o imagen, hasta 10 MB.</span>
                    </label>
                    <p x-show="muyGrande" x-cloak class="m-0 text-[13px] text-error">Ese archivo pesa más de 10 MB. Probá con un PDF más liviano.</p>
                </div>
            @endif

            @if ($errors->has('documento'))
                <p class="m-0 text-[13px] text-error">{{ $errors->first('documento') }}</p>
            @endif

            <div class="flex gap-[13px] p-[18px] rounded-[14px] bg-superficie border border-borde">
                <span class="box-content size-[38px] flex-none rounded-[10px] bg-white border border-primario-borde flex items-center justify-center">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#0E7480" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6Z"></path><polyline points="9 12 11.5 14.5 15.5 10"></polyline></svg>
                </span>
                <div class="flex flex-col gap-[5px]">
                    <span class="text-[14px] font-semibold text-tinta">Qué gana tu taller</span>
                    <p class="m-0 text-[13.5px] leading-[1.55] text-tinta-suave text-pretty">Los talleres verificados llevan un distintivo en su perfil y en las cotizaciones que mandan. Revisamos el documento en un día hábil y no lo compartimos con nadie.</p>
                </div>
            </div>
        </div>
    </x-onboarding.cuerpo>

    <x-onboarding.pie omitible />
</div>
