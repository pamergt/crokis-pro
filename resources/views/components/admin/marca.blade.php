{{--
    Marca del panel interno: «crokis» y el sello ADMIN, con enlace a Inicio.
    `clara` es la del sidebar oscuro (escritorio); sin ella, la compacta de la
    topbar en móvil.
--}}
@props(['clara' => false])

<a href="{{ route('admin.inicio') }}" {{ $attributes->class(['flex items-center no-underline', $clara ? 'gap-[9px]' : 'gap-[7px]']) }}>
    <span class="font-bold tracking-[-.02em] {{ $clara ? 'text-[19px] text-white' : 'text-[16px] text-tinta' }}">crokis</span>
    <span class="bg-coral font-bold uppercase text-white {{ $clara ? 'px-2 py-[3px] rounded-[6px] text-[10.5px] tracking-[.08em]' : 'px-[7px] py-0.5 rounded-[5px] text-[9.5px] tracking-[.07em]' }}">Admin</span>
</a>
