<?php

namespace App\Livewire\Taller\MiCuenta;

use App\Models\Comunicacion\PreferenciaNotificacion;
use App\Models\Seguridad\Usuario;
use App\Services\Comunicacion\Notificador;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Mi cuenta → Notificaciones: qué avisos recibe la persona autenticada y por
 * dónde. El catálogo sale de config/avisos.php; se guarda una fila por aviso.
 */
class Avisos extends Component
{
    use ConModoEdicion;

    /**
     * Borrador de los interruptores: aviso → canal → encendido.
     *
     * @var array<string, array{en_app: bool, por_correo: bool}>
     */
    public array $canales = [];

    public function mount(): void
    {
        $this->cargar();
    }

    /**
     * Deja encendidos, por los dos canales, solo los avisos importantes.
     */
    public function soloLoImportante(): void
    {
        if (! $this->editando) {
            return;
        }

        foreach (self::catalogo() as $clave => $aviso) {
            $importante = (bool) ($aviso['importante'] ?? false);

            $this->canales[$clave] = ['en_app' => $importante, 'por_correo' => $importante];
        }
    }

    public function guardar(): void
    {
        if (! $this->editando) {
            return;
        }

        $usuario = $this->usuario();

        DB::transaction(function () use ($usuario): void {
            foreach (array_keys(self::catalogo()) as $clave) {
                PreferenciaNotificacion::query()->updateOrCreate(
                    ['usuario_id' => $usuario->getKey(), 'aviso' => $clave],
                    ['en_app' => $this->encendido($clave, 'en_app'), 'por_correo' => $this->encendido($clave, 'por_correo')],
                );
            }
        });

        $this->cerrarEdicion();
    }

    public function render(): View
    {
        $avisos = self::catalogo();

        return view('livewire.taller.mi-cuenta.avisos', [
            'avisos' => $avisos,
            'resumen' => sprintf(
                '%d de %d avisos en la app · %d también por correo',
                $this->cuantos('en_app'),
                count($avisos),
                $this->cuantos('por_correo'),
            ),
        ]);
    }

    protected function cargar(): void
    {
        $notificador = app(Notificador::class);
        $usuario = $this->usuario();

        $this->canales = [];

        foreach (array_keys(self::catalogo()) as $clave) {
            $this->canales[$clave] = $notificador->preferencia($usuario, $clave);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function catalogo(): array
    {
        return config('avisos.catalogo');
    }

    private function usuario(): Usuario
    {
        return Auth::user();
    }

    /**
     * Lee el borrador sin confiar en su forma: viene del navegador.
     */
    private function encendido(string $aviso, string $canal): bool
    {
        return filter_var(data_get($this->canales, "{$aviso}.{$canal}"), FILTER_VALIDATE_BOOLEAN);
    }

    private function cuantos(string $canal): int
    {
        return count(array_filter(
            array_keys(self::catalogo()),
            fn (string $aviso): bool => $this->encendido($aviso, $canal),
        ));
    }
}
