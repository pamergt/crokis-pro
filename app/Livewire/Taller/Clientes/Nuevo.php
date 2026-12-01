<?php

namespace App\Livewire\Taller\Clientes;

use App\Enums\FormaDePago;
use App\Enums\TipoCliente;
use App\Services\Clientes\RegistroDeClientes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Agregar un cliente a la cartera. Con el nombre y un teléfono ya se le
 * puede cotizar; la nota interna, si se escribe, queda como su primera nota.
 * Pide `clientes.gestionar`. Las reglas del dato viven en `RegistroDeClientes`.
 */
#[Layout('components.layouts.taller', [
    'seccion' => 'clientes',
    'titulo' => 'Nuevo cliente',
    'subtitulo' => 'Agregar a tu cartera',
])]
class Nuevo extends Component
{
    public string $nombre = '';

    public string $tipo = TipoCliente::Empresa->value;

    public string $contacto = '';

    public string $telefono = '';

    public string $correo = '';

    public string $nit = '';

    public string $direccion = '';

    public string $forma_pago = FormaDePago::PREDETERMINADA->value;

    public string $nota = '';

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('clientes.gestionar');
    }

    public function guardar(RegistroDeClientes $registro): void
    {
        $this->authorize('clientes.gestionar');

        $cliente = $registro->crear(Auth::user(), [
            'nombre' => $this->nombre,
            'tipo' => $this->tipo,
            'contacto' => $this->contacto,
            'telefono' => $this->telefono,
            'correo' => $this->correo,
            'nit' => $this->nit,
            'direccion' => $this->direccion,
            'forma_pago' => $this->forma_pago,
        ], $this->nota);

        session()->put('clientes.aviso', "Guardaste a {$cliente->nombre} en tu cartera.");

        $this->redirectRoute('taller.clientes.detalle', $cliente->uuid);
    }

    public function render(): View
    {
        return view('livewire.taller.clientes.nuevo', [
            'tipos' => TipoCliente::opciones(),
            'formasDePago' => FormaDePago::opciones(),
        ]);
    }
}
