<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * «Copiar de otra sucursal»: trae a la sucursal actual lo que le falta del
 * catálogo de otra sucursal de la misma persona (categorías con sus
 * características, servicios con todos sus campos y sus escalas de precio).
 * No copia precios especiales por cliente, pedidos, clientes ni nada operativo.
 *
 * Quien llama ya comprobó `catalogo.gestionar` en la sucursal actual (el destino);
 * `catalogo.ver` en la de origen se comprueba acá, con el rol que la persona tiene
 * en esa sucursal. El origen se lee dentro de su propio ámbito y se lleva a memoria;
 * recién después se escribe, dentro del ámbito del destino: ninguna consulta cruza
 * talleres. Todo se crea en una sola transacción: o queda completo o no queda nada.
 * Es idempotente: lo que ya existe por nombre se salta ({@see CopiaDeCatalogoPlan}).
 */
final class CopiaDeCatalogo
{
    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly CopiaDeCatalogoLectura $lectura,
        private readonly CopiaDeCatalogoEscritura $escritura,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Las sucursales de las que la persona puede copiar hacia la actual, por nombre.
     *
     * @return list<array{uuid: string, nombre: string}>
     */
    public function origenes(Usuario $usuario): array
    {
        return $this->lectura->membresiasDeOrigen($usuario, $this->destino())
            ->map(static fn (Membresia $membresia): array => ['uuid' => $membresia->taller->uuid, 'nombre' => $membresia->taller->nombre])
            ->all();
    }

    /**
     * Qué se copiaría desde esa sucursal, sin cambiar nada.
     *
     * @throws CopiaDeCatalogoNoDisponible
     */
    public function vistaPrevia(Usuario $usuario, string $origenUuid): CopiaDeCatalogoResumen
    {
        $destino = $this->destino();
        $contenido = $this->lectura->leer($usuario, $destino, $origenUuid);

        return $this->planear($contenido)->resumen($contenido->origen->nombre);
    }

    /**
     * Copia lo que falta y lo anota en la bitácora.
     *
     * @throws CopiaDeCatalogoNoDisponible
     */
    public function copiar(Usuario $usuario, string $origenUuid): CopiaDeCatalogoResumen
    {
        $destino = $this->destino();
        $contenido = $this->lectura->leer($usuario, $destino, $origenUuid);

        return DB::transaction(function () use ($usuario, $destino, $contenido): CopiaDeCatalogoResumen {
            // Dos copias a la vez hacia el mismo taller se hacen una tras otra: la segunda ya ve lo que creó la primera.
            Taller::query()->whereKey($destino->getKey())->lockForUpdate()->firstOrFail();

            $plan = $this->planear($contenido);
            $resumen = $plan->resumen($contenido->origen->nombre);

            if ($resumen->nadaQueCopiar()) {
                return $resumen;
            }

            $this->escritura->escribir($plan);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'catalogo.copiado',
                "Copió el catálogo de «{$contenido->origen->nombre}»",
                $resumen->constancia(),
                sujeto: $destino,
                datos: [
                    'origen' => ['uuid' => $contenido->origen->uuid, 'nombre' => $contenido->origen->nombre],
                    'categorias_creadas' => $resumen->categoriasNuevas,
                    'servicios_creados' => $resumen->serviciosNuevos,
                    'categorias_saltadas' => $resumen->categoriasSaltadas(),
                    'servicios_saltados' => $resumen->serviciosSaltados,
                ],
                actor: $usuario,
                tallerId: $destino->getKey(),
            );

            return $resumen;
        });
    }

    /**
     * Compara lo leído con lo que ya hay en el taller del ámbito actual.
     */
    private function planear(CopiaDeCatalogoContenido $contenido): CopiaDeCatalogoPlan
    {
        return CopiaDeCatalogoPlan::armar(
            $contenido->categorias,
            Categoria::query()->with('caracteristicas')->get(),
            Servicio::query()->get(['id', 'categoria_id', 'nombre']),
        );
    }

    /**
     * La sucursal en la que se trabaja: la que recibe la copia.
     */
    private function destino(): Taller
    {
        $destino = $this->contexto->taller();

        if ($destino === null || $this->contexto->esPlataforma()) {
            throw new LogicException('Copiar un catálogo necesita una sucursal de destino en el ámbito.');
        }

        return $destino;
    }
}
