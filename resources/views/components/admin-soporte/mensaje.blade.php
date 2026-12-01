{{--
    Un mensaje del hilo. `$mensaje` llega resuelto desde AtencionDetalleDeTicket:
    los del taller van a la izquierda y los de Crokis, a la derecha.
--}}
@props(['mensaje'])

@php($delTaller = $mensaje['esDelTaller'])

<div class="flex gap-[10px] {{ $delTaller ? 'justify-start' : 'justify-end' }}">
    @if ($delTaller)
        <span class="size-[30px] flex-none rounded-[9px] bg-superficie flex items-center justify-center text-[10.5px] font-semibold text-tinta-suave" aria-hidden="true">{{ $mensaje['iniciales'] }}</span>
    @endif

    <div class="max-w-[84%] lg:max-w-[78%] flex flex-col gap-1">
        <div class="flex flex-wrap items-baseline gap-[7px] {{ $delTaller ? 'justify-start' : 'justify-end' }}">
            <span class="text-[12px] font-semibold text-tinta">{{ $mensaje['autor'] }}</span>
            <span class="text-[11px] text-gris">{{ $mensaje['hora'] }}</span>
        </div>
        <div class="px-[13px] py-[11px] rounded-xl border {{ $delTaller ? 'bg-superficie-clara border-borde' : 'bg-primario-suave border-primario-linea' }}">
            <span class="text-[13px] leading-[1.55] text-pretty whitespace-pre-line [overflow-wrap:anywhere] {{ $delTaller ? 'text-tinta' : 'text-primario-fuerte' }}">{{ $mensaje['texto'] }}</span>
        </div>
    </div>

    @unless ($delTaller)
        <span class="size-[30px] flex-none rounded-[9px] bg-primario flex items-center justify-center text-[10.5px] font-semibold text-white" aria-hidden="true">{{ $mensaje['iniciales'] }}</span>
    @endunless
</div>
