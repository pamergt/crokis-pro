{{-- Ícono «copiar» (dos hojas) para «Copiar de otra sucursal»; no está en config/iconos.php. --}}
@props(['tamano' => 17, 'trazo' => 2])

<svg {{ $attributes->class('flex-none') }} width="{{ $tamano }}" height="{{ $tamano }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $trazo }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"></rect><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"></path></svg>
