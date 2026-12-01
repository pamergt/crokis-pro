{{-- Botón primario con «+» de la barra de las pestañas (Crear plan, Crear cupón). --}}
<button type="button" {{ $attributes }}
        class="flex items-center justify-center gap-2 min-h-[42px] w-full lg:w-auto px-4 bg-primario text-white border-0 rounded-[9px] text-[13.5px] font-semibold shadow-boton hover:brightness-[1.08] hover:-translate-y-px">
    <x-icono nombre="mas" tamano="16" trazo="2.2" />
    {{ $slot }}
</button>
