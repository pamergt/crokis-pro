{{--
    Franjas de estado de una sección en modo edición: «editando», «error» (hay
    campos marcados) y «guardando» mientras dura la petición de `guardar`.
--}}
@props(['conErrores' => false])

@if ($conErrores)
    <x-admin-configuracion.aviso tipo="error" wire:loading.remove wire:target="guardar">Revisá los campos marcados: hay datos que no podemos guardar así.</x-admin-configuracion.aviso>
@else
    <x-admin-configuracion.aviso tipo="editando" wire:loading.remove wire:target="guardar">Estás editando ajustes globales: aplican a todos los talleres.</x-admin-configuracion.aviso>
@endif
<x-admin-configuracion.aviso tipo="guardando" wire:loading.flex wire:target="guardar">Guardando los ajustes de la plataforma…</x-admin-configuracion.aviso>
