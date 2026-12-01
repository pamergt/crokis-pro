<?php

namespace App\Livewire\Taller;

use App\Livewire\Taller\Onboarding\Capacidad;
use App\Livewire\Taller\Onboarding\Datos;
use App\Livewire\Taller\Onboarding\Equipo;
use App\Livewire\Taller\Onboarding\Maquinas;
use App\Livewire\Taller\Onboarding\Tecnicas;
use App\Livewire\Taller\Onboarding\Verificacion;
use App\Models\Plataforma\Taller;
use App\Services\Taller\Onboarding\AsistenteDeAlta;
use App\Services\Taller\Onboarding\ResumenDeAlta;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Asistente de alta del taller recién activado. La pantalla completa sale de
 * la URL: la bienvenida, uno de los seis pasos (cada uno es un componente
 * aparte con su propio formulario) o el cierre con el resumen.
 *
 * Acá solo vive el marco: la barra de pasos, «Empezar» y «Terminar después».
 * A un paso se entra solo si los obligatorios anteriores ya están completos.
 */
#[Layout('components.layouts.asistente', ['titulo' => 'Configuración inicial'])]
class Onboarding extends Component
{
    /** @var array<string, class-string<Component>> */
    private const PASOS = [
        'datos' => Datos::class,
        'tecnicas' => Tecnicas::class,
        'capacidad' => Capacidad::class,
        'maquinas' => Maquinas::class,
        'equipo' => Equipo::class,
        'verificacion' => Verificacion::class,
    ];

    /** Nulo es la bienvenida. */
    #[Locked]
    public ?string $paso = null;

    public function mount(AsistenteDeAlta $asistente, ?string $paso = null): void
    {
        $this->autorizar();

        $taller = $this->taller();

        if ($paso !== null && ! $asistente->puedeEntrar($taller, $paso)) {
            $this->redirect(AsistenteDeAlta::url($asistente->pasoAlQueVolver($taller)), navigate: true);

            return;
        }

        $this->paso = $paso;
    }

    public function empezar(AsistenteDeAlta $asistente): void
    {
        $this->autorizar();

        $asistente->llegoA($this->taller(), 'datos');

        $this->redirect(AsistenteDeAlta::url('datos'), navigate: true);
    }

    /**
     * El alta sigue pendiente, pero se puede trabajar.
     */
    public function terminarDespues(): void
    {
        $this->autorizar();

        AsistenteDeAlta::posponer($this->taller());

        $this->redirectRoute('taller.inicio', navigate: true);
    }

    public function render(AsistenteDeAlta $asistente, ResumenDeAlta $resumen): View
    {
        $this->autorizar();

        $taller = $this->taller();
        $alcanzables = $asistente->alcanzables($taller);
        $posicion = $this->paso === null ? -1 : (int) array_search($this->paso, AsistenteDeAlta::PASOS, true);

        return view('livewire.taller.onboarding', [
            'taller' => $taller,
            'contador' => 'Paso '.($posicion + 1).' de '.count(AsistenteDeAlta::PASOS),
            'pasos' => array_map(static fn (string $id, int $indice): array => [
                'id' => $id,
                'numero' => $indice + 1,
                'etiqueta' => AsistenteDeAlta::DETALLE[$id]['etiqueta'],
                'opcional' => in_array($id, AsistenteDeAlta::OPCIONALES, true),
                'hecho' => $indice < $posicion,
                'activo' => $indice === $posicion,
                'alcanzable' => in_array($id, $alcanzables, true),
            ], AsistenteDeAlta::PASOS, array_keys(AsistenteDeAlta::PASOS)),
            'componente' => self::PASOS[$this->paso] ?? null,
            'resumen' => $this->paso === 'listo' ? $resumen->de($taller) : null,
        ]);
    }

    private function autorizar(): void
    {
        $this->authorize('usuarios.gestionar');
        $this->authorize('taller.editar');
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }
}
