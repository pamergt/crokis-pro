<?php

namespace App\Livewire\Taller;

use App\Services\Soporte\CentroDeAyuda;
use App\Services\Soporte\EnlacesDeAyuda;
use App\Services\Soporte\VotosDeAyuda;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Las preguntas frecuentes: búsqueda, temas, la lista agrupada y el «¿Te sirvió?».
 *
 * Carga diferida: la página responde de una vez con el skeleton y las preguntas
 * llegan en una segunda petición. La pregunta abierta es solo de interfaz (Alpine
 * la abre y la cierra sin ir al servidor); el servidor solo la reinicia cuando
 * cambia la búsqueda o el tema.
 */
#[Lazy]
class AyudaPreguntas extends Component
{
    public string $consulta = '';

    /** Clave del tema que se está viendo, o `todos`. Solo cambia con {@see self::elegirTema()}. */
    #[Locked]
    public string $tema = CentroDeAyuda::TODOS;

    /** Clave de la pregunta abierta. Es solo de interfaz: no se guarda. */
    public ?string $abierta = null;

    public function mount(CentroDeAyuda $centro): void
    {
        $this->authorize('ayuda.ver');

        $this->abierta = $centro->primeraClave();
    }

    /**
     * El skeleton: la búsqueda, los temas con su conteo y las filas de carga.
     */
    public function placeholder(): View
    {
        $centro = app(CentroDeAyuda::class);

        return view('livewire.taller.ayuda-preguntas-cargando', [
            'temas' => $centro->temas(),
            'total' => $centro->total(),
        ]);
    }

    public function updatedConsulta(): void
    {
        $this->consulta = mb_substr($this->consulta, 0, CentroDeAyuda::LARGO_MAXIMO_DE_BUSQUEDA);
        $this->abierta = null;
    }

    public function elegirTema(string $tema, CentroDeAyuda $centro): void
    {
        if (! $centro->existeElTema($tema)) {
            return;
        }

        $this->tema = $tema;
        $this->abierta = null;
    }

    /**
     * «Ver todas las preguntas», desde la búsqueda sin resultados.
     */
    public function verTodas(CentroDeAyuda $centro): void
    {
        $this->consulta = '';
        $this->tema = CentroDeAyuda::TODOS;
        $this->abierta = $centro->primeraClave();
    }

    public function votar(string $pregunta, bool $util, VotosDeAyuda $votos): void
    {
        $this->authorize('ayuda.ver');

        $votos->votar(Auth::user(), $pregunta, $util);
    }

    public function render(CentroDeAyuda $centro, VotosDeAyuda $votos, EnlacesDeAyuda $enlaces): View
    {
        $this->authorize('ayuda.ver');

        $grupos = $centro->grupos($this->tema, $this->consulta);
        $usuario = Auth::user();

        return view('livewire.taller.ayuda-preguntas', [
            'temas' => $centro->temas(),
            'total' => $centro->total(),
            'grupos' => $grupos,
            'votos' => $votos->deLaPersona($usuario, $grupos->flatMap(fn ($grupo) => $grupo->preguntas->modelKeys())),
            'enlaces' => $enlaces->para($usuario),
        ]);
    }
}
