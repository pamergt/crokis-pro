{{--
    Ayuda del workspace. Las preguntas llegan con su skeleton (carga diferida) y el
    panel para escribir a soporte vive aparte. `leading-[normal]`: el prototipo no
    fija interlineado, así que el texto usa el de la fuente.
--}}
<div class="box-border px-[18px] pt-[18px] pb-[22px] lg:px-7 lg:pt-6 lg:pb-9 leading-[normal]">
    <div class="w-full max-w-[920px] mx-auto flex flex-col gap-[18px]">
        <livewire:taller.ayuda-preguntas />
        <livewire:taller.ayuda-contacto />
    </div>
</div>
