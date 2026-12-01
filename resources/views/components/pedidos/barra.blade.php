{{--
    Barra de Pedidos: pestañas Lista / Tablero / Entregas, «Nuevo pedido», y
    (en Lista y Tablero) los filtros por estado, la búsqueda y el rango de fechas.

    `conteos` y `filtros` nulos dibujan la barra del skeleton: sin cifras y con
    los controles apagados. `conFiltros` falso (pestaña Entregas, estado vacío
    o de error) deja solo la fila de pestañas.
--}}
@props(['vista', 'puedeCrear' => false, 'puedeVerEntregas' => false, 'conteos' => null, 'filtros' => null, 'conFiltros' => true, 'clienteFiltrado' => null])

@use('App\Enums\EstadoPedido')
@use('App\Services\Pedidos\ConsultaDePedidos')

@php
    $filtros ??= ['estado' => 'todos', 'rango' => 'todo', 'busqueda' => '', 'cliente' => ''];
    $pestanas = ['lista' => 'Lista', 'tablero' => 'Tablero'] + ($puedeVerEntregas ? ['entregas' => 'Entregas'] : []);
    // Los filtros que no son los de por defecto viajan al cambiar de pestaña.
    $filtrosDeLaUrl = array_filter([
        'estado' => $filtros['estado'] === 'todos' ? null : $filtros['estado'],
        'fechas' => $filtros['rango'] === 'todo' ? null : $filtros['rango'],
        'q' => $filtros['busqueda'] === '' ? null : $filtros['busqueda'],
        'cliente' => $filtros['cliente'] === '' ? null : $filtros['cliente'],
    ]);

    $chips = [['id' => 'todos', 'etiqueta' => 'Todos', 'corta' => 'Todos']];
    foreach (EstadoPedido::flujo() as $estado) {
        $chips[] = ['id' => $estado->value, 'etiqueta' => $estado->etiqueta(), 'corta' => $estado->etiquetaCorta()];
    }
    // Borradores y rechazados solo aparecen si hay, y solo en la lista: no son columnas del tablero.
    if ($vista === 'lista' && $conteos !== null) {
        foreach ([[EstadoPedido::Borrador, 'Borradores'], [EstadoPedido::Rechazado, 'Rechazados']] as [$estado, $plural]) {
            if ($conteos[$estado->value] > 0) {
                $chips[] = ['id' => $estado->value, 'etiqueta' => $plural, 'corta' => $plural];
            }
        }
    }
@endphp

<div class="flex flex-col gap-[14px]">
    <div class="flex flex-wrap items-center gap-3">
        <nav aria-label="Vistas de pedidos" class="flex p-[3px] bg-superficie border border-borde rounded-[10px] gap-[3px]">
            @foreach ($pestanas as $id => $etiqueta)
                @php($activa = $id === $vista)
                <a href="{{ route('taller.pedidos', array_filter(['vista' => $id === 'lista' ? null : $id]) + ($id === 'entregas' ? [] : $filtrosDeLaUrl)) }}" @if ($activa) aria-current="page" @endif
                   class="min-h-[38px] px-[15px] flex items-center rounded-lg text-[13px] font-semibold no-underline {{ $activa ? 'bg-white text-primario hover:text-primario shadow-[0_1px_3px_rgba(18,51,58,.12)]' : 'bg-transparent text-gris hover:text-gris' }}">{{ $etiqueta }}</a>
            @endforeach
        </nav>

        @if ($conFiltros)
            <input type="search" aria-label="Buscar pedidos" placeholder="Cliente, número o producto" maxlength="80"
                   @if ($conteos === null) disabled @else wire:model.live.debounce.300ms="busqueda" @endif
                   class="order-last lg:order-none w-full lg:w-[270px] lg:ml-auto h-10 box-border px-3 text-[13px] text-tinta bg-white border-[1.5px] border-borde rounded-[9px] outline-none placeholder:text-gris-suave focus:border-primario">
        @endif

        @if ($puedeCrear)
            <a href="{{ route('taller.pedidos.crear') }}"
               class="flex items-center justify-center gap-[9px] min-h-11 w-full lg:w-auto {{ $conFiltros ? '' : 'lg:ml-auto' }} px-[18px] bg-primario text-white hover:text-white rounded-[10px] text-[14.5px] font-semibold no-underline shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Nuevo pedido
            </a>
        @endif
    </div>

    @if ($conFiltros)
        <div class="flex flex-wrap items-center gap-[10px]">
            {{-- Pedidos de un cliente (viene de «Ver todos los pedidos» en Clientes): se quita con la ×. --}}
            @if ($clienteFiltrado !== null)
                <button type="button" wire:click="quitarCliente" aria-label="Quitar el filtro del cliente {{ $clienteFiltrado }}"
                        class="flex items-center gap-[7px] min-h-[38px] pl-[13px] pr-[11px] bg-primario-suave border-[1.5px] border-primario rounded-full text-[13px] font-semibold text-primario">
                    {{ $clienteFiltrado }}
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg>
                </button>
            @endif
            @foreach ($chips as $chip)
                @php($activo = $filtros['estado'] === $chip['id'])
                @php($clases = 'flex items-center gap-[7px] min-h-[38px] px-[13px] border-[1.5px] rounded-full text-[13px] '.($activo ? 'bg-primario-suave border-primario text-primario font-semibold' : 'bg-white border-borde text-tinta font-normal'))
                @if ($conteos === null)
                    <span class="{{ $clases }}">
                        <span class="lg:hidden">{{ $chip['corta'] }}</span><span class="hidden lg:inline">{{ $chip['etiqueta'] }}</span>
                        <x-esqueleto class="h-3 w-2" />
                    </span>
                @else
                    <button type="button" wire:click="$set('estado', '{{ $chip['id'] }}')" @if ($activo) aria-pressed="true" @else aria-pressed="false" @endif
                            class="{{ $clases }} hover:border-primario">
                        <span class="lg:hidden">{{ $chip['corta'] }}</span><span class="hidden lg:inline">{{ $chip['etiqueta'] }}</span>
                        <span class="text-[12px] {{ $activo ? 'text-primario' : 'text-gris' }}">{{ $conteos[$chip['id']] }}</span>
                    </button>
                @endif
            @endforeach

            <select aria-label="Filtrar por fecha" @if ($conteos === null) disabled @else wire:model.live="rango" @endif
                    class="ml-auto flex-none h-10 box-border px-3 text-[13px] text-tinta bg-white border-[1.5px] border-borde rounded-[9px] outline-none focus:border-primario">
                @foreach (ConsultaDePedidos::RANGOS as $valor => $texto)
                    <option value="{{ $valor }}" @selected($filtros['rango'] === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </div>
    @endif
</div>
