{{--
    Planes y suscripciones. Marco de las tres pestañas: el relleno del contenido
    y, dentro, el componente de la pestaña con su skeleton de carga diferida.
    El buscador vive en la topbar del shell y avisa con `shell-buscar`.
--}}
<div class="min-h-full flex flex-col box-border px-4 pt-4 pb-5 lg:px-[22px] lg:pt-[18px] lg:pb-[30px] leading-[normal]">
    @if ($pestana === 'cupones')
        <livewire:admin.planes.lista-de-cupones lazy />
    @elseif ($pestana === 'suscripciones')
        <livewire:admin.planes.lista-de-suscripciones lazy />
    @else
        <livewire:admin.planes.lista-de-planes lazy />
    @endif
</div>
