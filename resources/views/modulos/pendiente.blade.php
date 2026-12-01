{{-- Estado «en construcción» de un módulo, dentro del shell que corresponda. --}}
<x-dynamic-component :component="'layouts.'.$shell" :seccion="$item['id']">
    <div class="px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-[26px] lg:pb-9">
        <div class="w-full max-w-[1180px] mx-auto">
            <div class="flex flex-col items-center gap-4 px-6 py-[60px] border border-dashed border-primario-borde rounded-2xl bg-superficie-clara text-center">
                <span class="size-[54px] rounded-[14px] bg-superficie flex items-center justify-center text-primario">
                    <x-icono :nombre="$item['icono']" tamano="26" trazo="1.8" />
                </span>
                <div class="flex flex-col gap-[7px] max-w-[420px]">
                    <h2 class="m-0 text-[21px] font-semibold tracking-[-.01em]">{{ $item['etiqueta'] }}</h2>
                    <p class="m-0 text-[14.5px] leading-[1.6] text-gris text-pretty">Este módulo ya tiene su lugar en el menú y sus datos en la base. La pantalla llega en la siguiente entrega.</p>
                </div>
                @if ($item['id'] !== 'inicio')
                    <x-boton variante="secundario" :href="$urlInicio">Volver a Inicio</x-boton>
                @endif
            </div>
        </div>
    </div>
</x-dynamic-component>
