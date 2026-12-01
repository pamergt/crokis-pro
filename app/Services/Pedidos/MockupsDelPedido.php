<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El mockup que se le manda al cliente para que lo apruebe. Cada versión
 * nueva reemplaza a la anterior como «la vigente»; el cliente no entra al
 * sistema, así que quien atiende registra cuándo se lo mandó y cuándo lo
 * aprobó. Solo se toca mientras el pedido sigue abierto.
 */
final class MockupsDelPedido
{
    public const DISCO = 'local';

    public const MAXIMO_KB = 20_480;

    public function __construct(private readonly AvisosDePedidos $avisos) {}

    /**
     * Reglas de validación de la imagen del mockup (se muestra en pantalla,
     * por eso solo imágenes que un navegador abre sin riesgo).
     *
     * @return list<string>
     */
    public static function reglas(): array
    {
        return ['file', 'max:'.self::MAXIMO_KB, 'mimes:png,jpg,jpeg,webp'];
    }

    /**
     * @throws ValidationException
     */
    public function subirVersion(Pedido $pedido, UploadedFile $imagen, Usuario $actor): Mockup
    {
        $this->exigirAbierto($pedido);

        $siguiente = (int) Mockup::query()->where('pedido_id', $pedido->getKey())->max('version') + 1;
        $ruta = $imagen->storeAs("pedidos/{$pedido->uuid}/mockups", "v{$siguiente}-".Str::uuid7().'.'.strtolower($imagen->getClientOriginalExtension()), self::DISCO);

        if ($ruta === false) {
            throw ValidationException::withMessages(['mockup' => 'No pudimos guardar la imagen. Volvé a intentar.']);
        }

        try {
            return DB::transaction(function () use ($pedido, $siguiente, $ruta, $actor): Mockup {
                $version = $pedido->mockups()->create(['taller_id' => $pedido->taller_id, 'version' => $siguiente, 'archivo_ruta' => $ruta])->refresh();

                $this->registrar($pedido, $actor, 'pedido.mockup_subido', "Mockup subido (versión {$siguiente})");

                return $version;
            });
        } catch (\Throwable $error) {
            Storage::disk(self::DISCO)->delete($ruta);

            throw $error;
        }
    }

    /**
     * Deja anotado que la versión vigente se le mandó al cliente.
     *
     * @throws ValidationException
     */
    public function enviar(Pedido $pedido, Usuario $actor): Mockup
    {
        $this->exigirAbierto($pedido);

        return DB::transaction(function () use ($pedido, $actor): Mockup {
            $version = $this->vigente($pedido);
            $version->forceFill(['enviado_at' => now()])->save();

            $this->registrar($pedido, $actor, 'pedido.mockup_enviado', "Mockup enviado al cliente (versión {$version->version})");

            return $version;
        });
    }

    /**
     * Registra la aprobación del cliente y avisa al equipo.
     *
     * @throws ValidationException
     */
    public function aprobar(Pedido $pedido, Usuario $actor): Mockup
    {
        $this->exigirAbierto($pedido);

        $version = DB::transaction(function () use ($pedido, $actor): Mockup {
            $version = $this->vigente($pedido);

            if ($version->estado === EstadoMockup::Aprobado) {
                throw ValidationException::withMessages(['mockup' => 'Esa versión del mockup ya está aprobada.']);
            }

            $version->forceFill(['estado' => EstadoMockup::Aprobado, 'aprobado_at' => now(), 'enviado_at' => $version->enviado_at ?? now()])->save();

            $this->registrar($pedido, $actor, 'pedido.mockup_aprobado', 'Arte y mockup listos', "Versión {$version->version} aprobada por el cliente");

            return $version;
        });

        $this->avisos->mockupAprobado($pedido, $actor, $pedido->cliente->nombre);

        return $version;
    }

    private function vigente(Pedido $pedido): Mockup
    {
        return Mockup::query()->where('pedido_id', $pedido->getKey())->orderByDesc('version')->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['mockup' => 'Todavía no hay un mockup. Subí el primero.']);
    }

    private function exigirAbierto(Pedido $pedido): void
    {
        if (! in_array($pedido->estado, EstadoPedido::enCurso(), true) || $pedido->entregado_at !== null) {
            throw ValidationException::withMessages(['mockup' => 'Este pedido ya no está abierto: el mockup no se puede cambiar.']);
        }
    }

    private function registrar(Pedido $pedido, Usuario $actor, string $evento, string $etiqueta, ?string $detalle = null): void
    {
        PedidoHistorial::query()->create([
            'pedido_id' => $pedido->getKey(),
            'evento' => $evento,
            'etiqueta' => $etiqueta,
            'detalle' => $detalle,
            'usuario_id' => $actor->getKey(),
            'ocurrido_at' => now(),
        ]);
    }
}
