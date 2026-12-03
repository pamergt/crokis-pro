{{--
    Asistente de alta del taller. Tres pantallas, según el paso:
    bienvenida (sin paso), los seis pasos con su marco, y el cierre «listo».
--}}
@if ($paso === null)

    {{-- Bienvenida --}}
    <div class="w-full h-full flex items-stretch">
        <div class="hidden lg:flex lg:box-content flex-[0_0_42%] relative bg-primario px-11 py-12 flex-col justify-between overflow-hidden">
            <div class="absolute inset-0 opacity-15 bg-[repeating-linear-gradient(0deg,rgba(255,255,255,.9)_0_1px,transparent_1px_26px),repeating-linear-gradient(90deg,rgba(255,255,255,.9)_0_1px,transparent_1px_26px)]"></div>
            <div class="absolute inset-0 opacity-[.22] bg-[repeating-linear-gradient(45deg,rgba(255,255,255,.5)_0_1px,transparent_1px_78px)]"></div>
            <div class="absolute -right-[100px] top-24 box-content size-[340px] border-2 border-white/20 rounded-full"></div>
            <div class="absolute right-9 -bottom-[150px] box-content size-[280px] border-2 border-white/[.13] rounded-full"></div>

            <div class="relative flex items-center gap-[9px]">
                <div class="size-[10px] rounded-full bg-coral"></div>
                <span class="text-[13px] font-semibold tracking-[.14em] uppercase text-white/[.82]">crokis pro</span>
            </div>
            <div class="relative flex flex-col gap-[26px] max-w-[380px]">
                <h2 class="m-0 text-[37px] leading-[1.16] font-semibold text-white tracking-[-.01em] text-pretty">Unos minutos ahora, orden todo el año.</h2>
                <p class="m-0 text-[15.5px] leading-[1.6] text-white/[.86]">Con lo que nos contés armamos tu tablero de producción, tus tiempos de entrega y las capacidades de tu taller.</p>
            </div>
            <p class="relative m-0 text-[13px] text-white/[.62]">Hecho en Guatemala para talleres de Guatemala.</p>
        </div>

        <div class="flex-1 min-w-0 flex flex-col items-center justify-between gap-6 overflow-auto bg-white px-[22px] pt-[30px] pb-[22px] lg:bg-superficie lg:px-10 lg:pt-11 lg:pb-[26px]">
            <div class="w-full max-w-[430px] m-auto bg-white box-border flex flex-col gap-[26px] lg:max-w-[460px] lg:border lg:border-borde lg:rounded-2xl lg:shadow-tarjeta lg:p-9">
                <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-7 lg:h-8 w-auto self-start block">

                <div class="flex flex-col gap-2">
                    <h1 class="m-0 text-[25px] lg:text-[29px] leading-[1.2] font-semibold tracking-[-.01em] text-pretty [overflow-wrap:anywhere]">¡Bienvenido a Crokis, {{ $taller->nombre }}!</h1>
                    <p class="m-0 text-[15px] leading-[1.6] text-gris text-pretty">Configuremos tu taller en unos minutos. Si necesitás, podés terminar después.</p>
                </div>

                <div class="flex flex-col gap-3 p-[18px] rounded-[14px] bg-superficie border border-borde">
                    @foreach ([
                        ['Los datos de tu taller', 'Nombre, ubicación, teléfono y cobertura de entrega.'],
                        ['Lo que producís', 'Serigrafía, bordado, litografía offset, impresión digital… lo que ofrezcás.'],
                        ['Tu capacidad', 'Cuánto podés sacar por semana, aunque sea aproximado.'],
                    ] as [$titulo, $descripcion])
                        <div class="flex gap-3 items-start">
                            <span class="box-content size-6 flex-none rounded-full bg-white border-[1.5px] border-primario-borde flex items-center justify-center text-[12px] font-semibold text-primario">{{ $loop->iteration }}</span>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[14.5px] font-medium text-tinta">{{ $titulo }}</span>
                                <span class="text-[13.5px] leading-[1.5] text-gris">{{ $descripcion }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-col gap-[14px]">
                    <x-boton tamano="grande" ancho wire:click="empezar" wire:loading.attr="disabled" wire:target="empezar">Empezar</x-boton>
                    <button type="button" wire:click="terminarDespues"
                            class="self-center -my-[13px] py-[13px] bg-transparent border-0 px-0 text-[13.5px] font-medium text-primario hover:underline">Terminar después</button>
                </div>
            </div>
        </div>
    </div>

@elseif ($paso === 'listo')

    {{-- Cierre: lo que quedó configurado y lo que falta --}}
    <div class="w-full h-full flex flex-col">
        <div class="flex-none flex items-center justify-between gap-4 px-[22px] py-[18px] lg:px-10 lg:py-6">
            <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-7 lg:h-8 w-auto block">
            <span class="min-w-0 truncate text-[12.5px] font-medium text-gris-suave">{{ $taller->nombre }}</span>
        </div>

        <div class="flex-1 min-h-0 overflow-auto box-border px-[22px] pt-2 pb-7 lg:px-10 lg:pt-3 lg:pb-[34px]">
            <div class="w-full max-w-[560px] m-auto flex flex-col items-center gap-6 text-center">
                <div class="relative size-[clamp(84px,16vh,110px)] flex items-center justify-center">
                    <div class="absolute inset-0 rounded-full bg-exito-suave"></div>
                    <div class="absolute inset-[7px] rounded-full border-[1.5px] border-dashed border-[#BFE3CF]"></div>
                    <svg class="relative size-[clamp(38px,7vh,50px)]" viewBox="0 0 24 24" fill="none" stroke="#2E9E6B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                </div>

                <div class="flex flex-col gap-[9px]">
                    <h1 class="m-0 text-[27px] lg:text-[clamp(28px,5vh,34px)] leading-[1.18] font-semibold tracking-[-.02em] text-pretty">¡Tu taller está listo!</h1>
                    <p class="m-0 text-[15.5px] leading-[1.6] text-gris text-pretty">Ya podés empezar a registrar órdenes. Esto es lo que quedó configurado.</p>
                </div>

                <div class="w-full box-content flex flex-col gap-px border border-borde rounded-[14px] overflow-hidden text-left">
                    @foreach ($resumen['configurado'] as $fila)
                        <div class="flex items-center justify-between gap-[14px] px-4 py-[14px] bg-white border-b border-borde">
                            <div class="flex items-center gap-[11px] min-w-min">
                                <span class="size-[22px] flex-none rounded-full bg-exito flex items-center justify-center">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                </span>
                                <span class="text-[14.5px] font-medium text-tinta">{{ $fila['etiqueta'] }}</span>
                            </div>
                            <span class="text-[13.5px] text-gris text-right">{{ $fila['valor'] }}</span>
                        </div>
                    @endforeach
                </div>

                @if ($resumen['pendiente'] !== [])
                    <div class="w-full box-content flex flex-col gap-3 p-[18px] rounded-[14px] bg-superficie border border-borde text-left">
                        <p class="m-0 text-[14px] font-semibold text-tinta">Cuando tengás un momento</p>
                        @foreach ($resumen['pendiente'] as $pendiente)
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-[13.5px] leading-[1.5] text-gris">{{ $pendiente['texto'] }}</span>
                                <a href="{{ \App\Services\Taller\Onboarding\AsistenteDeAlta::url($pendiente['paso']) }}" wire:navigate
                                   class="-my-[13px] py-[13px] text-[13.5px] font-medium text-primario no-underline whitespace-nowrap hover:underline">{{ $pendiente['accion'] }}</a>
                            </div>
                        @endforeach
                    </div>
                @endif

                <x-boton tamano="grande" :href="route('taller.inicio')" class="w-full max-w-[320px]">Ir a mi panel</x-boton>
            </div>
        </div>
    </div>

@else

    {{-- Marco de los pasos: barra lateral (escritorio) o barra superior (móvil) y el paso --}}
    <div class="w-full h-full min-w-0 flex flex-col lg:flex-row">
        <aside class="hidden lg:flex lg:box-content flex-[0_0_300px] flex-col gap-7 overflow-auto bg-superficie border-r border-borde px-[26px] py-8">
            <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-7 w-auto flex-none self-start block">
            <div class="flex flex-col gap-[6px]">
                <span class="text-[11.5px] font-semibold tracking-[.12em] uppercase text-gris-suave">Configuración inicial</span>
                <span class="text-[13.5px] font-medium text-tinta">{{ $contador }}</span>
            </div>
            <nav aria-label="Pasos de la configuración inicial" class="flex flex-col gap-0.5">
                @foreach ($pasos as $item)
                    <x-onboarding.paso-lateral :paso="$item" />
                @endforeach
            </nav>
            <button type="button" x-on:click="$dispatch('onboarding-guardar-y-salir')"
                    class="mt-auto self-start bg-transparent border-0 p-0 text-[13px] font-medium text-gris hover:text-primario">Guardar y salir</button>
        </aside>

        <header class="lg:hidden flex-none flex flex-col gap-3 px-5 pt-4 pb-[14px] border-b border-borde">
            <div class="flex items-center justify-between gap-3">
                <img src="{{ asset('img/crokis-pro.png') }}" alt="crokis pro" class="h-6 w-auto block">
                <button type="button" x-on:click="$dispatch('onboarding-guardar-y-salir')"
                        class="min-h-11 -my-[14px] bg-transparent border-0 px-0 text-[12.5px] font-medium text-gris hover:text-primario">Guardar y salir</button>
            </div>
            <div class="flex flex-col gap-[7px]">
                <span class="text-[12px] font-medium text-gris">{{ $contador }}</span>
                <div class="flex gap-1" aria-hidden="true">
                    @foreach ($pasos as $item)
                        <span class="flex-1 h-1 rounded-full {{ $item['hecho'] || $item['activo'] ? 'bg-primario' : 'bg-borde' }}"></span>
                    @endforeach
                </div>
            </div>
        </header>

        @livewire($componente, key($paso))
    </div>

@endif
