{{-- Estado de error de Finanzas: no se pudo cargar la pantalla (por defecto, los cobros). «Volver a intentar» vuelve a pedirla. --}}
@props([
    'urlSoporte',
    'titulo' => 'No pudimos cargar tus cobros',
    'texto' => 'Se cortó la conexión con el servidor. Tus cobros están a salvo — volvé a intentar en un momento.',
])

<div class="flex flex-col items-center gap-[18px] px-6 py-[52px] border border-error-borde rounded-2xl bg-[#FDFAFA] text-center">
    <span class="size-14 rounded-full bg-error-suave flex items-center justify-center">
        <svg width="27" height="27" viewBox="0 0 24 24" fill="none" stroke="#E5484D" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><line x1="12" y1="8" x2="12" y2="13"></line><line x1="12" y1="16.5" x2="12.01" y2="16.5"></line></svg>
    </span>
    <div role="alert" class="flex flex-col gap-2 max-w-[420px]">
        <h2 class="m-0 text-[22px] font-semibold tracking-[-.01em]">{{ $titulo }}</h2>
        <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">{{ $texto }}</p>
    </div>
    <div class="flex flex-wrap justify-center gap-3">
        <button type="button" wire:click="$refresh" wire:loading.attr="disabled"
                class="min-h-[46px] px-5 bg-primario text-white rounded-[10px] text-[14.5px] font-semibold hover:brightness-[1.08]">Volver a intentar</button>
        <a href="{{ $urlSoporte }}"
           class="inline-flex items-center justify-center min-h-[46px] px-5 bg-white text-primario hover:text-primario border-[1.5px] border-primario rounded-[10px] text-[14.5px] font-semibold no-underline hover:bg-superficie">Contactar soporte</a>
    </div>
</div>
