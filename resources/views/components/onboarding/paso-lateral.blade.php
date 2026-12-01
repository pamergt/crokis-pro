{{--
    Un paso en la barra lateral del asistente (escritorio). Si el taller ya
    puede entrar a él es un enlace; si no, un renglón sin acción.
    `paso`: id, numero, etiqueta, opcional, hecho, activo, alcanzable.
--}}
@props(['paso'])

@php
    $punto = match (true) {
        $paso['hecho'] => 'bg-exito border-exito text-white',
        $paso['activo'] => 'bg-primario border-primario text-white',
        default => 'bg-white border-primario-borde text-gris-suave',
    };
    $clases = 'flex items-center gap-[11px] px-[10px] py-[9px] rounded-[9px] no-underline '.($paso['activo'] ? 'bg-white' : 'bg-transparent').($paso['alcanzable'] ? ' hover:bg-white' : '');
@endphp

@if ($paso['alcanzable'])
    <a href="{{ \App\Services\Taller\Onboarding\AsistenteDeAlta::url($paso['id']) }}" wire:navigate @if ($paso['activo']) aria-current="step" @endif class="{{ $clases }}">
@else
    <div class="{{ $clases }}">
@endif
    <span class="size-[27px] flex-none box-border rounded-full border-[1.5px] flex items-center justify-center text-[11.5px] font-semibold {{ $punto }}">
        @if ($paso['hecho'])
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
            <span class="sr-only">Completado:</span>
        @else
            {{ $paso['numero'] }}
        @endif
    </span>
    <span class="text-[13.5px] {{ $paso['activo'] ? 'text-tinta font-semibold' : 'text-gris font-normal' }}">{{ $paso['etiqueta'] }}</span>
    @if ($paso['opcional'])
        <span class="ml-auto text-[11px] text-gris-suave">opcional</span>
    @endif
@if ($paso['alcanzable'])
    </a>
@else
    </div>
@endif
