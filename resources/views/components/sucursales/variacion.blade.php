{{--
    Cuánto cambió una cifra contra el periodo anterior: la píldora de Reportes
    (verde si subió, roja si bajó, neutra sin cambio o sin periodo con qué comparar).
--}}
@props(['valor'])

@php
    [$fondo, $color, $flecha] = match (true) {
        $valor === null || $valor === 0 => ['bg-superficie', 'text-tinta-suave', 'M5 12h14'],
        $valor > 0 => ['bg-exito-suave', 'text-exito', 'M12 19V5m-6 6 6-6 6 6'],
        default => ['bg-coral-suave', 'text-coral-fuerte', 'M12 5v14m-6-6 6 6 6-6'],
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-[5px] px-2 py-[3px] rounded-full text-[11.5px] font-semibold tabular-nums whitespace-nowrap', $fondo, $color]) }}
      @if ($valor === null) title="Todavía no hay un periodo anterior con qué comparar" @endif>
    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $flecha }}"></path></svg>
    {{ $valor === null ? '—' : ($valor > 0 ? '+' : '').$valor.'%' }}
</span>
