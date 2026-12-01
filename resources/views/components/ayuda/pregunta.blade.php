{{--
    Una pregunta frecuente: título que abre y cierra la respuesta (Alpine, sin ir al
    servidor), con sus pasos numerados, el enlace al módulo y el «¿Te sirvió?».
    Va dentro de un contenedor con `x-data="{ abierta: … }"` (la clave de la abierta).

    pregunta: PreguntaFrecuente
    enlace:   URL del módulo al que lleva, o null (sin enlace, o el rol no puede entrar)
    voto:     true (sí), false (no) o null (todavía no votó)
--}}
@props(['pregunta', 'enlace' => null, 'voto' => null])

@php($clave = Js::from($pregunta->clave))

<div class="border-[1.5px] rounded-[13px] overflow-hidden"
     x-bind:class="abierta === {{ $clave }} ? 'border-primario-linea bg-superficie-clara' : 'border-borde bg-white'">
    <button type="button" x-on:click="abierta = abierta === {{ $clave }} ? null : {{ $clave }}"
            x-bind:aria-expanded="abierta === {{ $clave }}" aria-controls="ayuda-{{ $pregunta->clave }}"
            class="w-full flex items-start gap-3 px-4 py-[15px] bg-transparent border-0 text-left">
        <span class="flex-1 min-w-0 text-[14.5px] leading-[1.45] text-tinta text-pretty"
              x-bind:class="abierta === {{ $clave }} ? 'font-semibold' : 'font-medium'">{{ $pregunta->pregunta }}</span>
        <svg class="flex-none mt-0.5 transition-transform duration-[160ms] ease-out" x-bind:class="abierta === {{ $clave }} ? 'rotate-180 text-primario' : 'text-gris'"
             width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
    </button>

    <div id="ayuda-{{ $pregunta->clave }}" x-show="abierta === {{ $clave }}" x-cloak class="flex flex-col gap-3 px-4 pb-4">
        <p class="m-0 text-[13.5px] leading-[1.65] text-tinta-suave text-pretty">{{ $pregunta->respuesta }}</p>

        @if ($pregunta->pasos !== [])
            <ol class="m-0 p-0 list-none flex flex-col gap-[7px] px-[14px] py-[13px] rounded-[11px] bg-superficie border border-borde">
                @foreach ($pregunta->pasos as $numero => $paso)
                    <li class="flex items-start gap-[10px]">
                        <span class="size-5 flex-none rounded-full bg-primario text-white text-[11px] font-semibold flex items-center justify-center tabular-nums">{{ $numero + 1 }}</span>
                        <span class="flex-1 min-w-0 text-[13px] leading-[1.55] text-tinta text-pretty">{{ $paso }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($enlace && $pregunta->tieneEnlace())
            <a href="{{ $enlace }}" wire:navigate
               class="inline-flex items-center gap-[7px] self-start box-content min-h-10 px-[14px] bg-white border-[1.5px] border-borde rounded-[9px] text-[13px] font-semibold no-underline text-primario hover:text-primario hover:border-primario hover:bg-primario-suave">
                {{ $pregunta->enlace_etiqueta }}
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 6 15 12 9 18"></polyline></svg>
            </a>
        @endif

        <div class="flex flex-wrap items-center gap-[10px] pt-[11px] border-t border-borde-suave">
            <span class="text-[12.5px] text-gris" role="status">
                @if ($voto === true)
                    Gracias, nos sirve saberlo.
                @elseif ($voto === false)
                    Contanos qué falta con el botón de soporte.
                @else
                    ¿Te sirvió esta respuesta?
                @endif
            </span>
            <div class="flex gap-[7px]">
                <button type="button" wire:click="votar('{{ $pregunta->clave }}', true)" aria-label="Sí, me sirvió" aria-pressed="{{ $voto === true ? 'true' : 'false' }}"
                        @class([
                            'flex items-center gap-[6px] min-h-9 px-3 border-[1.5px] rounded-lg text-[12.5px] font-semibold hover:border-primario',
                            'bg-exito-suave border-exito-borde text-exito-fuerte' => $voto === true,
                            'bg-white border-borde text-tinta-suave' => $voto !== true,
                        ])>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 11h3l3-7a3 3 0 0 1 3 3v4h3l-2 8H7z"></path></svg>
                    Sí
                </button>
                <button type="button" wire:click="votar('{{ $pregunta->clave }}', false)" aria-label="No me sirvió" aria-pressed="{{ $voto === false ? 'true' : 'false' }}"
                        @class([
                            'flex items-center gap-[6px] min-h-9 px-3 border-[1.5px] rounded-lg text-[12.5px] font-semibold hover:border-primario',
                            'bg-ambar-suave border-ambar-borde text-ambar-fuerte' => $voto === false,
                            'bg-white border-borde text-tinta-suave' => $voto !== false,
                        ])>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 13h-3l-3 7a3 3 0 0 1-3-3v-4H5l2-8h10z"></path></svg>
                    No
                </button>
            </div>
        </div>
    </div>
</div>
