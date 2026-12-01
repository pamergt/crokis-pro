<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\EstadoSuscripcion;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Crea, edita, oculta y elimina planes. Quien llama ya comprobó el permiso
 * `admin.planes.gestionar`. Reglas fijas:
 *
 *  - no se oculta un plan visible con talleres suscritos, ni el plan base;
 *  - un plan sin precio mensual es gratuito, y el plan base nunca lleva precio;
 *  - el plan base no se elimina, ni uno que tenga o haya tenido suscripciones
 *    (los demás se eliminan de forma lógica);
 *  - un cambio de precio no toca las suscripciones en curso: cada una conserva
 *    su monto y la tarifa nueva le llega en su próxima renovación.
 *
 * Los datos son los de la tabla; en los límites, nulo o 0 significa «sin límite».
 * Los errores salen con el nombre de la columna.
 */
final class GestorDePlanes
{
    /** Tope de un precio: Q 999,999.99. */
    public const PRECIO_MAXIMO_CENTAVOS = 99_999_999;

    private const LIMITES = ['limite_usuarios', 'limite_pedidos_mes', 'limite_maquinas'];

    private const INCLUSIONES = ['incluye_reportes', 'incluye_inventario', 'incluye_capacidad', 'incluye_soporte_prioritario'];

    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * Talleres con una suscripción en curso a este plan (las canceladas ya no cuentan).
     */
    public function talleresSuscritos(Plan $plan): int
    {
        return $this->suscripcionesEnCurso($plan)->count();
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function crear(array $datos, Usuario $actor): Plan
    {
        $datos = $this->validar($datos);

        return DB::transaction(function () use ($datos, $actor): Plan {
            $plan = new Plan($datos);
            $plan->clave = $this->claveDisponible($datos['nombre']);
            $plan->orden = ((int) Plan::query()->withTrashed()->max('orden')) + 1;
            $plan->es_base = false;
            $plan->limite_talleres = 1;
            $plan->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.creado',
                "Creó el plan {$plan->nombre}",
                sujeto: $plan,
                datos: ['plan' => $datos],
                actor: $actor,
            );

            return $plan;
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function actualizar(Plan $plan, array $datos, Usuario $actor): Plan
    {
        $datos = $this->validar($datos, $plan);

        return DB::transaction(function () use ($plan, $datos, $actor): Plan {
            $plan = Plan::query()->lockForUpdate()->findOrFail($plan->getKey());

            if ($plan->visible && ! $datos['visible']) {
                $this->exigirQuePuedaOcultarse($plan);
            }

            if ($plan->es_base && $datos['precio_mensual_centavos'] > 0) {
                throw ValidationException::withMessages(['precio_mensual_centavos' => 'El plan base es gratuito: no se le puede poner precio.']);
            }

            $plan->fill($datos);
            $cambios = $plan->getDirty();

            if ($cambios === []) {
                return $plan;
            }

            $antes = array_intersect_key($plan->getOriginal(), $cambios);
            $plan->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.actualizado',
                "Editó el plan {$plan->nombre}",
                sujeto: $plan,
                datos: ['antes' => $antes, 'despues' => $cambios],
                actor: $actor,
            );

            return $plan;
        });
    }

    /**
     * @throws ValidationException si es el plan base o tiene talleres suscritos
     */
    public function ocultar(Plan $plan, Usuario $actor): void
    {
        DB::transaction(function () use ($plan, $actor): void {
            $plan = Plan::query()->lockForUpdate()->findOrFail($plan->getKey());

            if (! $plan->visible) {
                return;
            }

            $this->exigirQuePuedaOcultarse($plan);

            $plan->forceFill(['visible' => false])->save();

            $this->bitacora->registrar(Bitacora::CATEGORIA_PLAN, 'plan.ocultado', "Ocultó el plan {$plan->nombre}", sujeto: $plan, actor: $actor);
        });
    }

    public function publicar(Plan $plan, Usuario $actor): void
    {
        DB::transaction(function () use ($plan, $actor): void {
            $plan = Plan::query()->lockForUpdate()->findOrFail($plan->getKey());

            if ($plan->visible) {
                return;
            }

            $plan->forceFill(['visible' => true])->save();

            $this->bitacora->registrar(Bitacora::CATEGORIA_PLAN, 'plan.publicado', "Publicó el plan {$plan->nombre}", sujeto: $plan, actor: $actor);
        });
    }

    /**
     * Borrado lógico. Los cupones que solo valían para este plan quedan pausados.
     *
     * @throws ValidationException si es el plan base o alguna vez tuvo suscripciones
     */
    public function eliminar(Plan $plan, Usuario $actor): void
    {
        DB::transaction(function () use ($plan, $actor): void {
            $plan = Plan::query()->lockForUpdate()->findOrFail($plan->getKey());

            if ($plan->es_base) {
                throw ValidationException::withMessages(['plan' => 'El plan base no se puede eliminar.']);
            }

            // También cuenta el historial: la suscripción anterior de un taller sigue apuntando al plan.
            if (Suscripcion::query()->where('plan_id', $plan->getKey())->exists()) {
                throw ValidationException::withMessages(['plan' => 'No se puede eliminar: tiene suscripciones. Ocultalo para que no se contrate más.']);
            }

            $cuponesDelPlan = $plan->cupones()->pluck('plataforma.cupones.id');
            $plan->cupones()->detach();

            Cupon::query()
                ->whereIn('id', $cuponesDelPlan)
                ->where('aplica_a_todos', false)
                ->whereDoesntHave('planes')
                ->update(['activo' => false]);

            $plan->delete();

            $this->bitacora->registrar(Bitacora::CATEGORIA_PLAN, 'plan.eliminado', "Eliminó el plan {$plan->nombre}", sujeto: $plan, actor: $actor);
        });
    }

    /**
     * @throws ValidationException
     */
    private function exigirQuePuedaOcultarse(Plan $plan): void
    {
        if ($plan->es_base) {
            throw ValidationException::withMessages(['visible' => 'El plan base no se puede ocultar.']);
        }

        $suscritos = $this->talleresSuscritos($plan);

        if ($suscritos > 0) {
            throw ValidationException::withMessages([
                'visible' => 'No se puede ocultar: tiene '.($suscritos === 1 ? '1 taller suscrito' : "{$suscritos} talleres suscritos").'.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed> solo las columnas editables, ya normalizadas
     *
     * @throws ValidationException
     */
    private function validar(array $datos, ?Plan $plan = null): array
    {
        $datos['nombre'] = trim((string) ($datos['nombre'] ?? ''));
        $datos['descripcion'] = ($descripcion = trim((string) ($datos['descripcion'] ?? ''))) !== '' ? $descripcion : null;

        foreach (self::LIMITES as $limite) {
            $valor = $datos[$limite] ?? null;
            $datos[$limite] = $valor === 0 || $valor === '' ? null : $valor;
        }

        $precio = ['required', 'integer', 'min:0', 'max:'.self::PRECIO_MAXIMO_CENTAVOS];
        $limite = ['nullable', 'integer', 'min:1', 'max:1000000'];

        $validado = Validator::make($datos, [
            'nombre' => ['required', 'string', 'min:3', 'max:80', Rule::unique(Plan::class, 'nombre')->withoutTrashed()->ignore($plan?->getKey())],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'precio_mensual_centavos' => $precio,
            'precio_anual_centavos' => $precio,
            ...array_fill_keys(self::LIMITES, $limite),
            ...array_fill_keys([...self::INCLUSIONES, 'visible'], ['required', 'boolean']),
        ], [
            'nombre.required' => 'Poné el nombre del plan.',
            'nombre.min' => 'El nombre necesita al menos :min letras.',
            'nombre.max' => 'El nombre no puede pasar de :max caracteres.',
            'nombre.unique' => 'Ya hay un plan con ese nombre.',
            'descripcion.max' => 'La descripción no puede pasar de :max caracteres.',
            'precio_mensual_centavos.max' => 'El precio es demasiado alto.',
            'precio_anual_centavos.max' => 'El precio es demasiado alto.',
            'limite_usuarios.max' => 'El límite es demasiado alto.',
            'limite_pedidos_mes.max' => 'El límite es demasiado alto.',
            'limite_maquinas.max' => 'El límite es demasiado alto.',
        ])->validate();

        $validado['precio_mensual_centavos'] = (int) $validado['precio_mensual_centavos'];
        $validado['precio_anual_centavos'] = (int) $validado['precio_anual_centavos'];

        if ($validado['precio_mensual_centavos'] === 0 && $validado['precio_anual_centavos'] > 0) {
            throw ValidationException::withMessages(['precio_anual_centavos' => 'Un plan sin precio mensual es gratuito: dejá el anual en 0.']);
        }

        return $validado;
    }

    private function claveDisponible(string $nombre): string
    {
        $base = Str::limit(Str::slug($nombre) ?: 'plan', 34, '');
        $clave = $base;

        for ($intento = 2; Plan::query()->withTrashed()->where('clave', $clave)->exists(); $intento++) {
            $clave = "{$base}-{$intento}";
        }

        return $clave;
    }

    /**
     * @return Builder<Suscripcion>
     */
    private function suscripcionesEnCurso(Plan $plan): Builder
    {
        return Suscripcion::query()
            ->where('plan_id', $plan->getKey())
            ->vigentes()
            ->where('estado', '!=', EstadoSuscripcion::Cancelada);
    }
}
