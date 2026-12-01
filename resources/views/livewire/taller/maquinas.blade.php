{{--
    Máquinas y capacidad. Sin máquinas se dibuja el estado vacío; con ellas,
    la vista elegida (cada una con su skeleton de carga diferida).
--}}
<x-maquinas.pagina>
    @if ($vacio)
        <x-maquinas.vacio :puedeGestionar="$puedeGestionar" />
    @elseif ($vista === 'capacidad')
        <livewire:taller.maquinas.capacidad lazy />
    @else
        <livewire:taller.maquinas.lista lazy />
    @endif
</x-maquinas.pagina>
