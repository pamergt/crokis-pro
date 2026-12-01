{{--
    Cuerpo de un paso: encabezado (título y ayuda del paso), aviso de error
    opcional y el contenido, con scroll propio encima del pie de botones.
--}}
@props(['paso'])

<div class="flex-1 min-h-0 overflow-auto box-border px-5 pt-[22px] pb-[26px] lg:px-11 lg:pt-[38px] lg:pb-[34px]">
    <div class="w-full lg:max-w-[720px] mx-auto flex flex-col gap-[26px]">
        <div class="flex flex-col gap-[7px]">
            <h1 class="m-0 text-[23px] lg:text-[27px] leading-[1.22] font-semibold tracking-[-.01em] text-pretty">{{ \App\Services\Taller\Onboarding\AsistenteDeAlta::DETALLE[$paso]['titulo'] }}</h1>
            <p class="m-0 text-[14.5px] leading-[1.55] text-gris text-pretty">{{ \App\Services\Taller\Onboarding\AsistenteDeAlta::DETALLE[$paso]['ayuda'] }}</p>
        </div>

        @if ($errors->has('paso'))
            <x-alerta>{{ $errors->first('paso') }}</x-alerta>
        @endif

        {{ $slot }}
    </div>
</div>
