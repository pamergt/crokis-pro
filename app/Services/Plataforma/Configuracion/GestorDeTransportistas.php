<?php

namespace App\Services\Plataforma\Configuracion;

use App\Models\Plataforma\Transportista;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Administra la lista global de transportistas que consumen todos los talleres
 * en Entregas. Quien llama ya comprobó `admin.configuracion.gestionar` y validó
 * los datos; las reglas del negocio las exige esta clase.
 *
 * Apagar un transportista lo quita del selector de todos los talleres; los
 * envíos ya registrados conservan su transportista y su guía.
 */
final class GestorDeTransportistas
{
    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * @param  array{nombre: string, cobertura: string|null, prefijo_guia: string|null, rastreo: string|null}  $datos
     */
    public function crear(array $datos, Usuario $actor): Transportista
    {
        return DB::transaction(function () use ($datos, $actor): Transportista {
            $transportista = Transportista::query()->create([
                ...$datos,
                'clave' => $this->claveLibre($datos['nombre']),
                'activo' => true,
                'es_base' => false,
                'es_fijo' => false,
                'orden' => (int) Transportista::query()->max('orden') + 1,
            ]);

            $this->anotar("Agregó el transportista «{$transportista->nombre}»", $transportista, $actor, ['despues' => $datos]);

            return $transportista;
        });
    }

    /**
     * @param  array{nombre: string, cobertura: string|null, prefijo_guia: string|null, rastreo: string|null}  $datos
     */
    public function actualizar(Transportista $transportista, array $datos, Usuario $actor): void
    {
        $antes = $transportista->only(array_keys($datos));

        $transportista->fill($datos);

        if (! $transportista->isDirty()) {
            return;
        }

        DB::transaction(function () use ($transportista, $datos, $antes, $actor): void {
            $transportista->save();

            $this->anotar("Editó el transportista «{$transportista->nombre}»", $transportista, $actor, ['antes' => $antes, 'despues' => $datos]);
        });
    }

    /**
     * Enciende o apaga varios a la vez. «Mensajero propio» (fijo) no se puede apagar.
     *
     * @param  array<string, bool>  $estados  clave → disponible
     * @return int cuántos cambiaron
     *
     * @throws ValidationException si se intenta apagar un transportista fijo
     */
    public function aplicarEstados(array $estados, Usuario $actor): int
    {
        return DB::transaction(function () use ($estados, $actor): int {
            $cantidad = 0;

            foreach (Transportista::query()->whereIn('clave', array_keys($estados))->enOrden()->lockForUpdate()->get() as $transportista) {
                $disponible = $estados[$transportista->clave];

                if ($transportista->es_fijo && ! $disponible) {
                    throw ValidationException::withMessages(['estados' => "«{$transportista->nombre}» siempre está disponible: no se puede apagar."]);
                }

                if ($transportista->activo === $disponible) {
                    continue;
                }

                $transportista->forceFill(['activo' => $disponible])->save();

                $this->anotar(
                    ($disponible ? 'Encendió' : 'Apagó')." el transportista «{$transportista->nombre}»",
                    $transportista,
                    $actor,
                    ['antes' => ['activo' => ! $disponible], 'despues' => ['activo' => $disponible]],
                    $disponible ? 'Vuelve a salir en el selector de los talleres.' : 'Ya no sale en el selector de los talleres.',
                );

                $cantidad++;
            }

            return $cantidad;
        });
    }

    /**
     * Borra un transportista que nunca se usó. El fijo no se borra, y uno con
     * envíos tampoco: se apaga, para que sus envíos conserven la guía.
     *
     * @throws ValidationException
     */
    public function eliminar(Transportista $transportista, Usuario $actor): void
    {
        if ($transportista->es_fijo) {
            throw ValidationException::withMessages(['transportista' => "«{$transportista->nombre}» siempre está disponible: no se puede borrar."]);
        }

        DB::transaction(function () use ($transportista, $actor): void {
            if ($transportista->envios()->exists()) {
                throw ValidationException::withMessages(['transportista' => "«{$transportista->nombre}» ya tiene envíos registrados: no se puede borrar. Apagalo para que no salga en el selector."]);
            }

            $transportista->delete();

            $this->anotar("Borró el transportista «{$transportista->nombre}»", $transportista, $actor, ['antes' => $transportista->only(['clave', 'nombre', 'cobertura', 'prefijo_guia', 'rastreo'])]);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function anotar(string $descripcion, Transportista $transportista, Usuario $actor, array $datos, ?string $detalle = null): void
    {
        $this->bitacora->registrar(
            Bitacora::CATEGORIA_INTERNO,
            'configuracion.transportista',
            $descripcion,
            $detalle,
            sujeto: $transportista,
            datos: $datos,
            actor: $actor,
        );
    }

    /**
     * Clave única a partir del nombre («Cargo Expreso» → `cargo-expreso`, y `-2` si ya existe).
     */
    private function claveLibre(string $nombre): string
    {
        $base = Str::limit(Str::slug($nombre) ?: 'transportista', 34, '');
        $clave = $base;

        for ($n = 2; Transportista::query()->where('clave', $clave)->exists(); $n++) {
            $clave = "{$base}-{$n}";
        }

        return $clave;
    }
}
