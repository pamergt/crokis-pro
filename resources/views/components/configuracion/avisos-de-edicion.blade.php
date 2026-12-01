{{--
    Franja de estado de un formulario en modo edición: «editando», «error»
    (hay campos marcados) y «guardando» mientras dura la petición de `guardar`.
--}}
@props(['conErrores' => false])

@if ($conErrores)
    <x-configuracion.aviso tipo="error" wire:loading.remove wire:target="guardar">Revisá los campos marcados: hay datos que no podemos guardar así.</x-configuracion.aviso>
@else
    <x-configuracion.aviso tipo="editando" wire:loading.remove wire:target="guardar">Estás editando. Los cambios se aplican cuando le des a Guardar.</x-configuracion.aviso>
@endif
<x-configuracion.aviso tipo="guardando" wire:loading.flex wire:target="guardar">Guardando los cambios de tu taller…</x-configuracion.aviso>
