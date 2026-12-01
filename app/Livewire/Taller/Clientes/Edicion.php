<?php

namespace App\Livewire\Taller\Clientes;

use App\Enums\FormaDePago;
use App\Enums\TipoCliente;
use App\Models\Ventas\Cliente;
use App\Services\Clientes\RegistroDeClientes;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panel «Editar datos» de un cliente. Pide `clientes.gestionar` en cada
 * petición; las reglas del dato (y la de que un cliente con pedidos no se
 * elimina) viven en `RegistroDeClientes`.
 *
 * Al guardar o eliminar se vuelve a cargar la pantalla: el nombre del cliente
 * también está en la barra superior, que queda fuera de este componente.
 */
class Edicion extends Component
{
    #[Locked]
    public string $uuid = '';

    public string $nombre = '';

    public string $tipo = '';

    public string $forma_pago = '';

    public string $contacto = '';

    public string $puesto = '';

    public string $telefono = '';

    public string $nit = '';

    public string $correo = '';

    public string $direccion = '';

    /** Se pidió eliminar y falta la confirmación. */
    #[Locked]
    public bool $confirmando = false;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('clientes.gestionar');
    }

    public function mount(string $uuid): void
    {
        $cliente = $this->cliente($uuid);

        $this->uuid = $cliente->uuid;
        $this->nombre = $cliente->nombre;
        $this->tipo = $cliente->tipo;
        $this->forma_pago = $cliente->forma_pago;
        $this->contacto = (string) $cliente->contacto;
        $this->puesto = (string) $cliente->puesto;
        $this->telefono = $cliente->telefono;
        $this->nit = (string) $cliente->nit;
        $this->correo = (string) $cliente->correo;
        $this->direccion = (string) $cliente->direccion;
    }

    public function cerrar(): void
    {
        $this->dispatch('cerrar-panel');
    }

    public function guardar(RegistroDeClientes $registro): void
    {
        $this->authorize('clientes.gestionar');

        $cliente = $registro->actualizar(Auth::user(), $this->cliente($this->uuid), [
            'nombre' => $this->nombre,
            'tipo' => $this->tipo,
            'forma_pago' => $this->forma_pago,
            'contacto' => $this->contacto,
            'puesto' => $this->puesto,
            'telefono' => $this->telefono,
            'nit' => $this->nit,
            'correo' => $this->correo,
            'direccion' => $this->direccion,
        ]);

        session()->put('clientes.aviso', "Guardaste los cambios de {$cliente->nombre}.");

        $this->redirectRoute('taller.clientes.detalle', $cliente->uuid);
    }

    public function pedirEliminar(): void
    {
        $this->authorize('clientes.gestionar');

        $this->confirmando = true;
    }

    public function cancelarEliminar(): void
    {
        $this->confirmando = false;
    }

    public function eliminar(RegistroDeClientes $registro): void
    {
        $this->authorize('clientes.gestionar');

        $cliente = $this->cliente($this->uuid);

        $registro->eliminar(Auth::user(), $cliente);

        session()->put('clientes.aviso', "Eliminaste a {$cliente->nombre} de tu cartera.");

        $this->redirectRoute('taller.clientes');
    }

    public function render(): View
    {
        $cliente = $this->cliente($this->uuid);

        return view('livewire.taller.clientes.edicion', [
            'cliente' => $cliente,
            'tipos' => TipoCliente::opciones(),
            'formasDePago' => FormaDePago::opciones(),
            'tienePedidos' => RegistroDeClientes::tienePedidos($cliente),
        ]);
    }

    private function cliente(string $uuid): Cliente
    {
        return Cliente::query()->where('uuid', $uuid)->firstOrFail();
    }
}
