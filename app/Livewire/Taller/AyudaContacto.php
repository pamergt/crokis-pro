<?php

namespace App\Livewire\Taller;

use App\Enums\TemaDeTicket;
use App\Models\Seguridad\Usuario;
use App\Services\Soporte\RegistradorDeTickets;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «¿No resolviste tu duda?» y el panel «Escribir a soporte», que abre un
 * ticket del taller. Disponible para todos los roles (`ayuda.ver`).
 */
class AyudaContacto extends Component
{
    /** La pantalla desde la que se escribe: queda en el ticket. */
    private const PANTALLA = 'ayuda';

    #[Locked]
    public bool $abierto = false;

    /** Valor de un {@see TemaDeTicket}; el servicio lo valida al enviar. */
    public string $tema = 'pedidos';

    public string $asunto = '';

    public string $detalle = '';

    #[Locked]
    public bool $enviado = false;

    public function abrir(): void
    {
        $this->authorize('ayuda.ver');

        $this->abierto = true;
    }

    /**
     * Cierra el panel y lo deja en blanco para la próxima vez.
     */
    public function cerrar(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function enviar(RegistradorDeTickets $tickets): void
    {
        $this->authorize('ayuda.ver');

        if ($this->enviado) {
            return;
        }

        $this->resetValidation();

        $tickets->abrir($this->usuario(), $this->tema, $this->asunto, $this->detalle, self::PANTALLA);

        $this->enviado = true;
    }

    public function render(): View
    {
        return view('livewire.taller.ayuda-contacto', [
            'temas' => TemaDeTicket::cases(),
            'taller' => app(ContextoTaller::class)->taller(),
            'usuario' => $this->usuario(),
        ]);
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }
}
