<?php

namespace App\Services\Pedidos;

use App\Models\Seguridad\Usuario;
use App\Models\Ventas\ArchivoArte;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Models\Ventas\PedidoItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Los archivos de arte que el cliente entrega para un pedido. Se guardan
 * en el disco privado, bajo `pedidos/<uuid>/`, con un nombre aleatorio: el
 * nombre original solo queda en la base y la descarga pasa siempre por la
 * ruta autorizada del módulo.
 */
final class ArteDelPedido
{
    public const DISCO = 'local';

    /** Vectores, PNG y PDF: lo que dice el diseño. */
    public const EXTENSIONES = ['ai', 'eps', 'svg', 'pdf', 'png', 'jpg', 'jpeg', 'cdr'];

    /** El diseño promete hasta 50 MB; PHP y Livewire pueden poner un tope menor. */
    public const MAXIMO_KB = 51_200;

    /**
     * Reglas de validación de cada archivo subido.
     *
     * @return list<string>
     */
    public static function reglas(): array
    {
        return ['file', 'max:'.self::MAXIMO_KB, 'extensions:'.implode(',', self::EXTENSIONES)];
    }

    /**
     * Guarda los archivos en el producto del pedido.
     *
     * @param  list<UploadedFile>  $archivos
     * @return list<ArchivoArte>
     *
     * @throws ValidationException
     */
    public function guardar(Pedido $pedido, PedidoItem $item, array $archivos, Usuario $actor, bool $dejarRegistro = true): array
    {
        if ($item->pedido_id !== $pedido->getKey()) {
            throw ValidationException::withMessages(['arte' => 'Ese producto no es de este pedido.']);
        }

        $guardados = [];

        try {
            foreach ($archivos as $archivo) {
                $extension = strtolower($archivo->getClientOriginalExtension());

                $ruta = $archivo->storeAs("pedidos/{$pedido->uuid}", Str::uuid7().'.'.$extension, self::DISCO);

                if ($ruta === false) {
                    throw ValidationException::withMessages(['arte' => 'No pudimos guardar el archivo. Volvé a intentar.']);
                }

                $guardados[] = $ruta;
            }

            return DB::transaction(function () use ($pedido, $item, $archivos, $guardados, $actor, $dejarRegistro): array {
                $registros = [];

                foreach ($archivos as $posicion => $archivo) {
                    $registros[] = $item->archivos()->create([
                        'taller_id' => $pedido->taller_id,
                        'nombre' => Str::limit(basename($archivo->getClientOriginalName()), 255, ''),
                        'ruta' => $guardados[$posicion],
                        'tipo_mime' => $archivo->getMimeType() ?? 'application/octet-stream',
                        'tamano_bytes' => $archivo->getSize(),
                        'subido_por_id' => $actor->getKey(),
                    ]);
                }

                if ($dejarRegistro && $registros !== []) {
                    PedidoHistorial::query()->create([
                        'pedido_id' => $pedido->getKey(),
                        'evento' => 'pedido.arte_subido',
                        'etiqueta' => count($registros) === 1 ? 'Arte subido' : 'Arte subido ('.count($registros).' archivos)',
                        'detalle' => Str::limit(implode(', ', array_map(fn (ArchivoArte $registro): string => $registro->nombre, $registros)), 255, ''),
                        'usuario_id' => $actor->getKey(),
                        'ocurrido_at' => now(),
                    ]);
                }

                return $registros;
            });
        } catch (\Throwable $error) {
            // Nada queda huérfano en el disco si la base no pudo registrarlo.
            Storage::disk(self::DISCO)->delete($guardados);

            throw $error;
        }
    }

    public function eliminar(Pedido $pedido, ArchivoArte $archivo): void
    {
        if (! $pedido->items->contains('id', $archivo->pedido_item_id)) {
            throw ValidationException::withMessages(['arte' => 'Ese archivo no es de este pedido.']);
        }

        DB::transaction(fn () => $archivo->delete());

        Storage::disk(self::DISCO)->delete($archivo->ruta);
    }
}
