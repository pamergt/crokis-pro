{{--
    Cifra grande de Finanzas: ícono, etiqueta, valor, barra de avance y una línea de contexto.

    tono:   neutro | exito | aviso | alerta (el de «Por cobrar» cuando hay atrasados)
    trazos: los dos trazos del ícono (dibujan en un viewBox de 24)
    pct:    de 0 a 100, lo que llena la barra
--}}
@props(['tono' => 'neutro', 'etiqueta', 'valor', 'pista', 'pct', 'trazos'])

@php
    $estilos = [
        'neutro' => ['caja' => 'bg-white border-borde', 'icono' => 'bg-primario-suave text-primario', 'valor' => 'text-tinta', 'barra' => 'bg-primario-borde'],
        'exito' => ['caja' => 'bg-white border-borde', 'icono' => 'bg-exito-suave text-exito', 'valor' => 'text-primario', 'barra' => 'bg-primario'],
        'aviso' => ['caja' => 'bg-white border-borde', 'icono' => 'bg-ambar-suave text-ambar-fuerte', 'valor' => 'text-tinta', 'barra' => 'bg-ambar'],
        'alerta' => ['caja' => 'bg-[#FFFAF8] border-coral-borde', 'icono' => 'bg-coral-suave text-coral-fuerte', 'valor' => 'text-coral-fuerte', 'barra' => 'bg-coral'],
    ][$tono];
@endphp

<div class="flex flex-col gap-[10px] p-[18px] border rounded-2xl {{ $estilos['caja'] }}">
    <div class="flex items-center gap-[9px]">
        <span class="size-[30px] flex-none rounded-[9px] flex items-center justify-center {{ $estilos['icono'] }}">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                @foreach ($trazos as $d)
                    <path d="{{ $d }}"></path>
                @endforeach
            </svg>
        </span>
        <span class="text-[13px] font-medium text-tinta-suave">{{ $etiqueta }}</span>
    </div>
    <span class="text-[26px] lg:text-[29px] font-bold tracking-[-.01em] tabular-nums leading-[1.15] {{ $estilos['valor'] }}">{{ $valor }}</span>
    <div class="flex flex-col gap-[7px]">
        <span class="block h-[6px] rounded-full bg-[#E7EFEF] overflow-hidden" role="presentation">
            <span class="block h-full rounded-full {{ $estilos['barra'] }}" style="width:{{ min(100, max(0, $pct)) }}%"></span>
        </span>
        <span class="text-[12px] leading-[1.4] text-gris text-pretty">{{ $pista }}</span>
    </div>
</div>
