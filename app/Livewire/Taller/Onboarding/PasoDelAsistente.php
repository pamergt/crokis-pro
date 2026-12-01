<?php

namespace App\Livewire\Taller\Onboarding;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * Lo que tiene en común cada paso del asistente de alta: quién puede
 * usarlo, a dónde lleva «Atrás», «Omitir por ahora» y «Guardar y salir», y
 * cómo se pasa al paso siguiente.
 *
 * Cada paso es un componente aparte que guarda lo suyo con su propio servicio
 * y vuelve a comprobar los permisos en cada petición.
 */
trait PasoDelAsistente
{
    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function bootPasoDelAsistente(): void
    {
        $this->authorize('usuarios.gestionar');
        $this->authorize('taller.editar');
    }

    /**
     * El paso que dibuja este componente.
     */
    abstract protected function paso(): string;

    /**
     * Guarda lo que se alcance a guardar sin exigir nada, para salir a medio paso.
     *
     * @return bool falso si no se pudo y hay que quedarse (se muestran los errores)
     */
    abstract protected function guardarAlSalir(): bool;

    public function atras(): void
    {
        $anterior = AsistenteDeAlta::anterior($this->paso());

        $this->redirect(AsistenteDeAlta::url($anterior), navigate: true);
    }

    /**
     * «Omitir por ahora»: solo los pasos opcionales, y sin guardar nada.
     */
    public function omitir(): void
    {
        abort_unless(in_array($this->paso(), AsistenteDeAlta::OPCIONALES, true), 403);

        $this->avanzar();
    }

    /**
     * El enlace «Guardar y salir» está en el marco del asistente, fuera de este
     * componente: avisa por un evento.
     */
    #[On('onboarding-guardar-y-salir')]
    public function guardarYSalir(): void
    {
        $this->authorize('taller.editar');

        if (! $this->guardarAlSalir()) {
            return;
        }

        AsistenteDeAlta::posponer($this->taller());

        $this->redirectRoute('taller.inicio', navigate: true);
    }

    /**
     * Pasa al paso siguiente; si era el último, cierra el asistente.
     */
    protected function avanzar(): void
    {
        $asistente = app(AsistenteDeAlta::class);
        $siguiente = AsistenteDeAlta::siguiente($this->paso());

        if ($siguiente === 'listo') {
            $asistente->terminar($this->taller(), $this->usuario());
        } else {
            $asistente->llegoA($this->taller(), $siguiente);
        }

        $this->redirect(AsistenteDeAlta::url($siguiente), navigate: true);
    }

    protected function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }

    protected function usuario(): Usuario
    {
        return Auth::user() ?? abort(403);
    }
}
