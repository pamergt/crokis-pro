{{--
    Indicador de arriba del dashboard del panel: ícono, etiqueta, cifra y pista.
    El texto de la pista va en el slot. acento: color del ícono; tono: el de la caja.
--}}
@props(['etiqueta', 'icono', 'valor', 'acento', 'tono', 'enlace' => null])

<x-admin-inicio.caja :$tono :href="$enlace" class="gap-2 p-[15px] rounded-[13px]">
    <div class="flex items-center gap-2">
        <span class="size-[26px] flex-none rounded-[7px] flex items-center justify-center {{ match ($acento) {
            \App\Enums\TonoDelPanel::Exito => 'bg-exito-suave text-exito',
            \App\Enums\TonoDelPanel::Ambar => 'bg-ambar-suave text-ambar-fuerte',
            \App\Enums\TonoDelPanel::Coral => 'bg-coral-suave text-coral-fuerte',
            default => 'bg-primario-suave text-primario',
        } }}">
            <x-icono :nombre="$icono" tamano="14" trazo="2" />
        </span>
        <span class="flex-1 min-w-0 text-[12px] font-medium text-tinta-suave leading-[1.3]">{{ $etiqueta }}</span>
    </div>
    <span class="text-[23px] lg:text-[27px] font-bold tracking-[-.01em] tabular-nums leading-[1.1] whitespace-nowrap">{{ $valor }}</span>
    <span class="text-[11.5px] leading-[1.4] text-gris text-pretty">{{ $slot }}</span>
</x-admin-inicio.caja>
