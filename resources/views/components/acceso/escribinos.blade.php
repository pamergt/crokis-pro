{{-- Nota al pie de la tarjeta de acceso, con enlace a soporte. --}}
@props(['texto'])

<p class="m-0 text-[13px] leading-[1.55] text-gris text-center text-pretty">
    {{ $texto }}
    <a href="mailto:{{ config('crokis.soporte.correo') }}" class="text-primario font-medium no-underline hover:underline">Escribinos.</a>
</p>
