{{--
    Tarjeta de una sucursal: quién es, el rol de la persona ahí, sus acciones y sus cifras.
    $fila es un App\Services\Sucursales\FilaDeSucursal. Una pausada (taller suspendido) se ve atenuada,
    sin «Entrar»; si falló su lectura, la tarjeta lo dice y deja entrar igual. «Entrar» es el
    formulario de «Elegí tu taller»; «Ver reportes» entra y abre Reportes (acción del componente).
--}}
@props(['fila'])

@use('App\Services\Clientes\FormatoDeDinero')
@use('App\Services\Produccion\CargaNivel')
@use('App\Services\Sucursales\EstadoDeSucursal')

@php
    $cifras = $fila->cifras;
    $pausada = $fila->estado === EstadoDeSucursal::Pausada;
    $conError = $fila->estado === EstadoDeSucursal::ConError;
    $nivel = $cifras?->capacidad === null ? null : CargaNivel::de($cifras->capacidad, 100);
    $colorDeBarra = match ($nivel) {
        CargaNivel::Saturado => 'bg-coral',
        CargaNivel::AlLimite => 'bg-ambar',
        default => 'bg-primario',
    };
    $dinero = static fn (?int $centavos): ?string => $centavos === null ? null : FormatoDeDinero::entero($centavos);
    $cuenta = static fn (?int $cantidad): ?string => $cantidad === null ? null : number_format($cantidad);
    $botones = 'min-h-11! lg:min-h-10! w-full sm:w-auto sm:flex-1 lg:flex-none';
@endphp

<article {{ $attributes }} aria-label="{{ $fila->nombre }}" class="flex flex-col gap-4 p-[18px] border border-borde rounded-2xl {{ $pausada ? 'bg-superficie-clara' : 'bg-white' }}">
    <div class="flex flex-wrap items-center gap-x-[14px] gap-y-3">
        <div class="flex-1 min-w-[230px] flex items-center gap-[14px] {{ $pausada ? 'opacity-60' : '' }}">
            <span class="size-[46px] flex-none rounded-[11px] bg-primario-suave flex items-center justify-center text-[16px] font-semibold tracking-[.02em] text-primario">{{ $fila->iniciales }}</span>
            <div class="min-w-0 flex flex-col gap-[3px]">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 class="m-0 text-[15px] font-semibold text-tinta">{{ $fila->nombre }}</h3>
                    @if ($fila->actual)
                        <x-pildora bg="var(--color-primario-suave)" fg="var(--color-primario)" punto="var(--color-primario)" tamano="chico">Estás aquí</x-pildora>
                    @endif
                </div>
                <span class="text-[13px] text-gris">{{ $fila->zona ? $fila->zona.' · ' : '' }}Tu rol: {{ $fila->rol }}</span>
            </div>
        </div>

        @if ($pausada)
            <x-pildora bg="#FEF7EA" fg="#A5690A" punto="#F3A712">Cuenta pausada</x-pildora>
        @else
            <div class="w-full lg:w-auto flex flex-col sm:flex-row gap-2">
                @if ($fila->actual)
                    <x-boton :href="route('taller.inicio')" tamano="chico" :class="$botones">Entrar</x-boton>
                @else
                    {{-- El mismo formulario de «Elegí tu taller»: valida la membresía y respeta el modo soporte. --}}
                    <form method="POST" action="{{ route('acceso.talleres') }}" class="contents">
                        @csrf
                        <input type="hidden" name="taller" value="{{ $fila->uuid }}">
                        <x-boton type="submit" tamano="chico" :class="$botones">Entrar</x-boton>
                    </form>
                @endif

                @if ($cifras?->puedeVerReportes ?? true)
                    @if ($fila->actual)
                        <x-boton :href="route('taller.reportes')" variante="neutro" tamano="chico" :class="$botones">Ver reportes</x-boton>
                    @else
                        <x-boton wire:click="verReportes('{{ $fila->uuid }}')" wire:loading.attr="disabled" wire:target="verReportes" variante="neutro" tamano="chico" :class="$botones">Ver reportes</x-boton>
                    @endif
                @endif
            </div>
        @endif
    </div>

    @if ($pausada)
        <p class="m-0 pt-4 border-t border-borde-suave text-[13px] leading-[1.5] text-gris text-pretty">Esta sucursal tiene la cuenta pausada, así que no cuenta en los totales del grupo. Cuando se regularice vas a poder entrar y ver sus cifras acá.</p>
    @elseif ($conError)
        <div role="alert" class="flex flex-wrap items-center gap-x-[10px] gap-y-2 p-[13px] rounded-xl bg-ambar-suave border border-ambar-borde text-ambar-fuerte">
            <svg class="flex-none" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2.5 20h19z"></path><path d="M12 9v5M12 17h.01"></path></svg>
            <span class="flex-1 min-w-[200px] text-[13px] leading-[1.45] text-pretty"><strong class="font-semibold">No pudimos cargar esta sucursal.</strong> No cuenta en los totales por ahora; podés entrar igual.</span>
            <button type="button" wire:click="$refresh" wire:loading.attr="disabled" class="min-h-11 lg:min-h-0 px-[14px] py-[6px] rounded-[8px] border border-ambar-fuerte bg-transparent text-[13px] font-semibold text-ambar-fuerte hover:bg-white">Volver a intentar</button>
        </div>
    @else
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-x-4 gap-y-4 pt-4 border-t border-borde-suave">
            <x-sucursales.metrica etiqueta="Ventas" :valor="$dinero($cifras->ventasCentavos)"
                                  :motivo="$cifras->planSinReportes ? 'El plan de esta sucursal no incluye reportes' : 'No disponible con tu rol en esta sucursal'">
                @if ($cifras->ventasCentavos !== null)
                    <x-sucursales.variacion :valor="$fila->variacionDeVentas()" class="self-start" />
                @elseif ($cifras->planSinReportes)
                    <span class="text-[11.5px] leading-[1.35] text-gris">Plan sin reportes</span>
                @endif
            </x-sucursales.metrica>

            <x-sucursales.metrica etiqueta="Completados" :valor="$cuenta($cifras->completados)"
                                  :motivo="$cifras->planSinReportes ? 'El plan de esta sucursal no incluye reportes' : 'No disponible con tu rol en esta sucursal'" />

            <x-sucursales.metrica etiqueta="Activos" :valor="$cuenta($cifras->activos)" />

            <x-sucursales.metrica etiqueta="Atrasados" :valor="$cuenta($cifras->atrasados)" :tono="($cifras->atrasados ?? 0) > 0 ? 'peligro' : 'normal'" />

            <x-sucursales.metrica etiqueta="Por cobrar" :valor="$dinero($cifras->porCobrarCentavos)" />

            <x-sucursales.metrica etiqueta="Capacidad en uso" :valor="$cifras->capacidad === null ? null : $cifras->capacidad.'%'"
                                  motivo="No disponible: sin permiso para ver producción o sin horario de producción" :tono="$nivel === CargaNivel::Saturado ? 'peligro' : ($nivel === CargaNivel::AlLimite ? 'aviso' : 'normal')">
                @if ($cifras->capacidad !== null)
                    <x-reportes.barra :ancho="min(100, $cifras->capacidad)" :color="$colorDeBarra" grosor="h-[5px]" />
                @endif
            </x-sucursales.metrica>

            <x-sucursales.metrica etiqueta="Stock bajo" :valor="$cifras->stockBajo === null ? null : ($cifras->stockBajo === 1 ? '1 insumo' : number_format($cifras->stockBajo).' insumos')"
                                  :tono="($cifras->stockBajo ?? 0) > 0 ? 'aviso' : 'normal'" />
        </div>
    @endif
</article>
