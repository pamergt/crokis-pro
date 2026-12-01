<?php

namespace App\Livewire\Admin\Configuracion;

use App\Enums\TipoDeAuditoria;
use App\Services\Plataforma\Configuracion\ConsultaDeAuditoria;
use App\Services\Plataforma\Configuracion\ExportadorDeAuditoria;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Configuración → Auditoría: la bitácora de acciones sensibles, de solo lectura
 * (no se edita ni se borra desde el panel; se guarda 24 meses). Entra con la
 * actividad de plataforma; los chips filtran por tipo y «Todos» muestra todo.
 * Ver exige `admin.auditoria.ver`.
 */
#[Lazy]
class Auditoria extends Component
{
    use WithPagination;

    public string $busqueda = '';

    public string $filtro = ConsultaDeAuditoria::FILTRO_PLATAFORMA;

    /** Motivo por el que no se pudo exportar. */
    #[Locked]
    public ?string $aviso = null;

    public function boot(): void
    {
        $this->authorize('admin.configuracion.ver');
        $this->authorize('admin.auditoria.ver');
    }

    public function placeholder(): View
    {
        return view('livewire.admin.configuracion.cargando');
    }

    public function elegir(string $filtro): void
    {
        if (in_array($filtro, ConsultaDeAuditoria::filtros(), true)) {
            $this->filtro = $filtro;
            $this->resetPage();
        }
    }

    public function updatedBusqueda(): void
    {
        $this->resetPage();
    }

    public function exportar(ExportadorDeAuditoria $exportador): ?StreamedResponse
    {
        $this->authorize('admin.auditoria.ver');
        $this->aviso = null;

        try {
            return $exportador->descargar($this->filtroValido(), $this->busqueda, Auth::user());
        } catch (ValidationException $error) {
            $this->aviso = (string) collect($error->errors())->flatten()->first();

            return null;
        }
    }

    public function render(ConsultaDeAuditoria $auditoria): View
    {
        $conteos = $auditoria->conteos();
        $filtro = $this->filtroValido();
        $registros = $conteos[ConsultaDeAuditoria::FILTRO_TODOS] === 0
            ? null
            : $auditoria->consulta($filtro, $this->busqueda)->simplePaginate(ConsultaDeAuditoria::POR_PAGINA);

        return view('livewire.admin.configuracion.auditoria', [
            'vacio' => $registros === null,
            'chips' => $this->chips($conteos),
            'filtro' => $filtro,
            'registros' => $registros,
            'filas' => $registros === null ? [] : $auditoria->filas($registros->items()),
            'maximoExportable' => ExportadorDeAuditoria::LIMITE_DE_REGISTROS,
        ]);
    }

    /**
     * El filtro de la dirección puede venir manipulado: solo valen los de la lista.
     */
    private function filtroValido(): string
    {
        return in_array($this->filtro, ConsultaDeAuditoria::filtros(), true) ? $this->filtro : ConsultaDeAuditoria::FILTRO_PLATAFORMA;
    }

    /**
     * @param  array<string, int>  $conteos
     * @return list<array{id: string, etiqueta: string, cantidad: int, punto: string|null}>
     */
    private function chips(array $conteos): array
    {
        $chips = [['id' => ConsultaDeAuditoria::FILTRO_PLATAFORMA, 'etiqueta' => 'Plataforma', 'punto' => null]];

        foreach (TipoDeAuditoria::cases() as $tipo) {
            $chips[] = ['id' => $tipo->value, 'etiqueta' => $tipo->etiqueta(), 'punto' => $tipo->colores()['punto']];
        }

        $chips[] = ['id' => ConsultaDeAuditoria::FILTRO_TODOS, 'etiqueta' => 'Todos', 'punto' => null];

        return array_map(static fn (array $chip): array => [...$chip, 'cantidad' => $conteos[$chip['id']]], $chips);
    }
}
