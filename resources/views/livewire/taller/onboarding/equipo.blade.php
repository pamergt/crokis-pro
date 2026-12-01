{{-- Asistente de alta → Equipo (opcional): correo y rol, y la lista de invitaciones por enviar. --}}
<div class="flex-1 min-w-0 min-h-0 flex flex-col">
    <x-onboarding.cuerpo paso="equipo">
        <div class="flex flex-col gap-4">
            <form wire:submit="agregar" novalidate class="grid grid-cols-1 lg:grid-cols-[1fr_200px_auto] gap-3 items-end">
                <x-onboarding.campo id="ob-inv-correo" etiqueta="Correo de la persona" wire:model="correo" type="email" placeholder="nombre@taller.com" maxlength="190"
                                    inputmode="email" autocomplete="off" :invalido="$errors->has('correo')" />
                <x-onboarding.campo id="ob-inv-rol" etiqueta="Rol" select wire:model="rol" :invalido="$errors->has('rol')">
                    @foreach ($roles as $clave => $etiqueta)
                        <option value="{{ $clave }}">{{ $etiqueta }}</option>
                    @endforeach
                </x-onboarding.campo>
                <button type="submit" class="min-h-[46px] px-5 bg-white text-primario border-[1.5px] border-primario rounded-[10px] text-[14.5px] font-semibold hover:bg-superficie">Agregar</button>
            </form>

            @if ($errors->has('correo') || $errors->has('rol'))
                <p class="m-0 text-[13px] text-error">{{ $errors->first('correo') ?: $errors->first('rol') }}</p>
            @endif

            @if ($invitaciones !== [])
                <div class="flex flex-col gap-[10px]">
                    <span class="text-[12px] font-semibold tracking-[.1em] uppercase text-gris-suave">Invitaciones por enviar</span>
                    @foreach ($invitaciones as $posicion => $invitacion)
                        <div wire:key="invitacion-{{ $invitacion['correo'] }}" class="flex flex-col gap-2">
                            <div class="flex items-center gap-[13px] px-4 py-[13px] border {{ isset($rechazadas[$invitacion['correo']]) ? 'border-error-borde' : 'border-borde' }} rounded-xl">
                                <span class="size-9 flex-none rounded-full bg-primario-suave flex items-center justify-center text-[13px] font-semibold text-primario">{{ mb_strtoupper(mb_substr($invitacion['correo'], 0, 2)) }}</span>
                                <div class="flex-1 min-w-0 flex flex-col gap-0.5">
                                    <span class="truncate text-[14px] font-medium text-tinta">{{ $invitacion['correo'] }}</span>
                                    <span class="text-[12.5px] text-gris">{{ $roles[$invitacion['rol']] ?? $invitacion['rol'] }}</span>
                                </div>
                                <button type="button" wire:click="quitar({{ $posicion }})" aria-label="Quitar la invitación de {{ $invitacion['correo'] }}"
                                        class="size-11 lg:size-9 flex-none flex items-center justify-center bg-white border border-borde rounded-[9px] text-gris hover:border-error hover:text-error">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                </button>
                            </div>
                            @isset($rechazadas[$invitacion['correo']])
                                <p class="m-0 text-[13px] leading-[1.4] text-error">{{ $rechazadas[$invitacion['correo']] }}</p>
                            @endisset
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </x-onboarding.cuerpo>

    <x-onboarding.pie omitible />
</div>
