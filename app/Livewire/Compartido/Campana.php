<?php

namespace App\Livewire\Compartido;

use App\Models\Comunicacion\Notificacion;
use App\Services\Acceso\GestorSesiones;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Campana de notificaciones de la topbar (taller y admin).
 */
class Campana extends Component
{
    private const VISIBLES = 8;

    private const MAXIMO = 50;

    /** `taller` o `admin`: cada shell dibuja la campana con sus propias medidas y textos. */
    #[Locked]
    public string $variante = 'taller';

    public bool $verTodas = false;

    /**
     * @return Collection<int, Notificacion>
     */
    #[Computed]
    public function notificaciones(): Collection
    {
        return $this->consulta()
            ->latest('created_at')
            ->limit($this->verTodas ? self::MAXIMO : self::VISIBLES)
            ->get();
    }

    #[Computed]
    public function sinLeer(): int
    {
        return $this->consulta()->sinLeer()->count();
    }

    public function marcarTodasComoLeidas(): void
    {
        // Quien entra como soporte no puede dejar «leído» el aviso de su propia entrada.
        if (app(GestorSesiones::class)->impersonadorDe(request()) !== null) {
            return;
        }

        $this->consulta()->sinLeer()->update(['leida_at' => now()]);

        unset($this->notificaciones, $this->sinLeer);
    }

    public function mostrarTodas(): void
    {
        $this->verTodas = true;
    }

    public function render(): View
    {
        return view('livewire.compartido.campana');
    }

    /**
     * @return Builder<Notificacion>
     */
    private function consulta(): Builder
    {
        return Notificacion::query()->visiblesPara(Auth::user(), app(ContextoTaller::class)->tallerId());
    }
}
