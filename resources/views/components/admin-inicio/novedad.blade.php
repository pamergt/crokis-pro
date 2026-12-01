{{-- Una línea de «Actividad reciente». `$novedad` es una NovedadDelPanel. --}}
@props(['novedad'])

<div class="flex gap-[11px] py-[10px] border-b border-borde-suave">
    <span class="size-7 flex-none rounded-lg flex items-center justify-center {{ match ($novedad->tipo->tono()) {
        \App\Enums\TonoDelPanel::Exito => 'bg-exito-suave text-exito',
        \App\Enums\TonoDelPanel::Ambar => 'bg-ambar-suave text-ambar-fuerte',
        default => 'bg-primario-suave text-primario',
    } }}">
        <x-icono :nombre="$novedad->tipo->icono()" tamano="14" trazo="2" />
    </span>
    <div class="flex-1 min-w-0 flex flex-col gap-0.5">
        <span class="text-[12.5px] leading-[1.45] text-tinta text-pretty [overflow-wrap:anywhere]">{{ $novedad->texto }}</span>
        <span class="text-[11px] text-gris">{{ $novedad->detalle }}</span>
    </div>
    @if ($novedad->chip)
        <x-admin-inicio.chip :tono="$novedad->tonoDelChip" class="flex-none self-start">{{ $novedad->chip }}</x-admin-inicio.chip>
    @endif
</div>
