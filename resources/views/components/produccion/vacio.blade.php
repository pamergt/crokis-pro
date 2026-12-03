{{--
    Estado vacío de Producción: la semana no tiene nada programado (o, para el
    Operario, nada que sea suyo). Quien programa puede abrir la bandeja desde acá.
--}}
@props(['puedeProgramar' => false, 'enCarga' => false, 'urlDelCalendario' => '#'])

<div class="flex flex-col items-center gap-5 px-6 py-[52px] border border-borde rounded-2xl bg-superficie-clara text-center">
    <div class="relative size-28 flex items-center justify-center">
        <div class="absolute inset-0 rounded-full bg-superficie"></div>
        <div class="absolute inset-2 rounded-full border-[1.5px] border-dashed border-primario-borde"></div>
        <svg class="relative" width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="var(--color-primario)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M3 10h18M8 3v4M16 3v4"></path></svg>
    </div>
    <div class="flex flex-col gap-2 max-w-[440px]">
        <h2 class="m-0 text-[23px] font-semibold tracking-[-.01em]">Nada programado esta semana</h2>
        <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">
            @if ($puedeProgramar)
                Cuando le pongás día y máquina a un pedido, va a aparecer acá con su tiempo estimado y la carga del taller.
            @else
                Cuando te asignen un trabajo, va a aparecer acá con su día y su máquina.
            @endif
        </p>
    </div>
    @if ($puedeProgramar)
        @if ($enCarga)
            <a href="{{ $urlDelCalendario }}"
               class="inline-flex items-center justify-center min-h-12 px-[22px] bg-primario text-white hover:text-white rounded-[10px] text-[15px] font-semibold no-underline shadow-boton hover:brightness-[1.08]">Asignar pedidos pendientes</a>
        @else
            <button type="button" wire:click="alternarBandeja"
                    class="min-h-12 px-[22px] bg-primario text-white rounded-[10px] text-[15px] font-semibold shadow-boton hover:brightness-[1.08]">Asignar pedidos pendientes</button>
        @endif
    @endif
</div>
