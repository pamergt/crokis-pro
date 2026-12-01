<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\TipoDeCupon;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Crea, edita, pausa y activa cupones. Quien llama ya comprobó el permiso
 * `admin.planes.gestionar`. Reglas fijas:
 *
 *  - el código son letras mayúsculas A–Z y números, al menos 4, y no se repite;
 *  - aplica a uno o más planes de pago; si se eligen todos, queda como
 *    «todos los planes» y vale también para los que se publiquen después;
 *  - con la oferta «Solo Gratis» no se crean cupones;
 *  - un cupón creado no cambia de código, de tipo ni de valor: se extiende su
 *    vigencia, se le sube el límite de usos o se pausa.
 *
 * Los datos son los de la tabla (`limite_usos` nulo o 0 = sin límite) más
 * `planes`, la lista de uuid de planes. Los errores salen con esos nombres.
 */
final class GestorDeCupones
{
    public const MESES_MAXIMOS = 24;

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly OfertaDePlanes $oferta,
    ) {}

    /**
     * @param  array<string, mixed>  $datos  codigo, tipo, valor, limite_usos, valido_desde, valido_hasta, planes
     *
     * @throws ValidationException
     */
    public function crear(array $datos, Usuario $actor): Cupon
    {
        if ($this->oferta->soloGratis()) {
            throw ValidationException::withMessages(['codigo' => 'Con solo el plan Gratis no hay nada que descontar.']);
        }

        $datos['codigo'] = mb_strtoupper(trim((string) ($datos['codigo'] ?? '')));

        $validado = Validator::make($datos, [
            'codigo' => ['required', 'string', 'regex:/^[A-Z0-9]{4,40}$/', Rule::unique(Cupon::class, 'codigo')],
            'tipo' => ['required', Rule::enum(TipoDeCupon::class)],
            'valor' => ['required', 'integer', 'min:1', 'max:'.GestorDePlanes::PRECIO_MAXIMO_CENTAVOS],
            ...$this->reglasDeVigenciaYLimite(),
        ], [
            'codigo.required' => 'Poné el código del cupón.',
            'codigo.regex' => 'Usá entre 4 y 40 caracteres: letras sin tilde y números, sin espacios.',
            'codigo.unique' => 'Ya existe un cupón con ese código.',
            'tipo' => 'Elegí el tipo de descuento.',
            'valor' => 'Poné el valor del descuento.',
            ...$this->mensajesDeVigenciaYLimite(),
        ])->validate();

        $tipo = TipoDeCupon::from($validado['tipo']);
        $this->exigirValorCoherente($tipo, (int) $validado['valor']);
        $this->exigirVigencia($validado, comprobarFin: true);
        [$todos, $planes] = $this->resolverPlanes($datos['planes'] ?? []);

        return DB::transaction(function () use ($validado, $tipo, $todos, $planes, $actor): Cupon {
            $cupon = new Cupon([
                'codigo' => $validado['codigo'],
                'tipo' => $tipo,
                'valor' => (int) $validado['valor'],
                'limite_usos' => $this->limite($validado['limite_usos'] ?? null),
                'valido_desde' => $validado['valido_desde'],
                'valido_hasta' => $validado['valido_hasta'],
                'activo' => true,
                'aplica_a_todos' => $todos,
            ]);
            $cupon->save();
            $cupon->planes()->sync($planes);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.cupon_creado',
                "Creó el cupón {$cupon->codigo}",
                sujeto: $cupon,
                datos: ['tipo' => $tipo->value, 'valor' => $cupon->valor, 'limite_usos' => $cupon->limite_usos, 'planes' => $todos ? 'todos' : $planes],
                actor: $actor,
            );

            return $cupon->refresh();
        });
    }

    /**
     * Cambia la vigencia, el límite de usos o los planes. Es lo que hay detrás
     * de «Extender» y «Subir límite».
     *
     * @param  array<string, mixed>  $datos  limite_usos, valido_desde, valido_hasta, planes
     *
     * @throws ValidationException
     */
    public function actualizar(Cupon $cupon, array $datos, Usuario $actor): Cupon
    {
        $validado = Validator::make($datos, $this->reglasDeVigenciaYLimite(), $this->mensajesDeVigenciaYLimite())->validate();

        [$todos, $planes] = $this->resolverPlanes($datos['planes'] ?? []);

        return DB::transaction(function () use ($cupon, $validado, $todos, $planes, $actor): Cupon {
            $cupon = Cupon::query()->lockForUpdate()->findOrFail($cupon->getKey());
            $limite = $this->limite($validado['limite_usos'] ?? null);

            if ($limite !== null && $limite < $cupon->usos) {
                throw ValidationException::withMessages([
                    'limite_usos' => "El límite no puede ser menor a los {$cupon->usos} usos que ya tiene.",
                ]);
            }

            $cupon->fill([
                'limite_usos' => $limite,
                'valido_desde' => $validado['valido_desde'],
                'valido_hasta' => $validado['valido_hasta'],
                'aplica_a_todos' => $todos,
            ]);

            // La fecha de fin solo se vigila cuando se la cambia: un cupón vencido puede seguir editándose sin extenderlo.
            $this->exigirVigencia($validado, comprobarFin: $cupon->isDirty('valido_hasta'));

            $cambios = $cupon->getDirty();
            $antes = array_intersect_key($cupon->getOriginal(), $cambios);
            $cupon->save();
            $cupon->planes()->sync($planes);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.cupon_actualizado',
                "Editó el cupón {$cupon->codigo}",
                sujeto: $cupon,
                datos: ['antes' => $antes, 'despues' => $cambios, 'planes' => $todos ? 'todos' : $planes],
                actor: $actor,
            );

            return $cupon;
        });
    }

    /**
     * @throws ValidationException si el cupón ya está vencido o agotado
     */
    public function pausar(Cupon $cupon, Usuario $actor): void
    {
        $this->cambiarInterruptor($cupon, false, 'cupon_pausado', 'Pausó', $actor);
    }

    /**
     * @throws ValidationException si el cupón ya está vencido o agotado
     */
    public function activar(Cupon $cupon, Usuario $actor): void
    {
        $this->cambiarInterruptor($cupon, true, 'cupon_activado', 'Activó', $actor);
    }

    private function cambiarInterruptor(Cupon $cupon, bool $activo, string $evento, string $verbo, Usuario $actor): void
    {
        DB::transaction(function () use ($cupon, $activo, $evento, $verbo, $actor): void {
            $cupon = Cupon::query()->lockForUpdate()->findOrFail($cupon->getKey());

            // Un cupón vencido o agotado se arregla extendiéndolo o subiéndole el límite, no con el interruptor.
            if ($cupon->estado()->estaCerrado()) {
                throw ValidationException::withMessages([
                    'cupon' => 'Un cupón '.mb_strtolower($cupon->estado()->etiqueta()).' no se pausa ni se activa: extendelo o subile el límite.',
                ]);
            }

            if ($cupon->activo === $activo) {
                return;
            }

            $cupon->forceFill(['activo' => $activo])->save();

            $this->bitacora->registrar(Bitacora::CATEGORIA_PLAN, "plan.{$evento}", "{$verbo} el cupón {$cupon->codigo}", sujeto: $cupon, actor: $actor);
        });
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglasDeVigenciaYLimite(): array
    {
        return [
            'limite_usos' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'valido_desde' => ['required', 'date_format:Y-m-d'],
            'valido_hasta' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mensajesDeVigenciaYLimite(): array
    {
        return [
            'limite_usos' => 'El límite de usos tiene que ser un número entero.',
            'valido_desde' => 'Elegí desde cuándo vale.',
            'valido_hasta' => 'Elegí hasta cuándo vale.',
        ];
    }

    /**
     * @throws ValidationException
     */
    private function exigirValorCoherente(TipoDeCupon $tipo, int $valor): void
    {
        $mensaje = match (true) {
            $tipo === TipoDeCupon::Porcentaje && $valor > 100 => 'El porcentaje va de 1 a 100.',
            $tipo === TipoDeCupon::MesesGratis && $valor > self::MESES_MAXIMOS => 'Pueden ser hasta '.self::MESES_MAXIMOS.' meses gratis.',
            default => null,
        };

        if ($mensaje !== null) {
            throw ValidationException::withMessages(['valor' => $mensaje]);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    private function exigirVigencia(array $datos, bool $comprobarFin): void
    {
        $desde = Carbon::parse($datos['valido_desde'])->startOfDay();
        $hasta = Carbon::parse($datos['valido_hasta'])->startOfDay();

        if ($hasta->lt($desde)) {
            throw ValidationException::withMessages(['valido_hasta' => 'La vigencia no puede terminar antes de empezar.']);
        }

        if ($comprobarFin && $hasta->lt(today())) {
            throw ValidationException::withMessages(['valido_hasta' => 'Esa fecha ya pasó: elegí una de hoy en adelante.']);
        }
    }

    /**
     * Los planes de pago elegidos. Si son todos los que hay, el cupón queda
     * como «todos los planes» y no se guarda la lista.
     *
     * @param  array<mixed>  $uuids
     * @return array{0: bool, 1: list<int>} aplica a todos, ids de los planes elegidos
     *
     * @throws ValidationException
     */
    private function resolverPlanes(array $uuids): array
    {
        $uuids = array_values(array_unique(array_filter($uuids, 'is_string')));

        if ($uuids === []) {
            throw ValidationException::withMessages(['planes' => 'Elegí al menos un plan de pago.']);
        }

        $dePago = Plan::query()->dePago()->get(['id', 'uuid']);
        $elegidos = $dePago->whereIn('uuid', $uuids);

        if ($elegidos->count() !== count($uuids)) {
            throw ValidationException::withMessages(['planes' => 'Alguno de los planes no existe o es gratuito.']);
        }

        $todos = $elegidos->count() === $dePago->count();

        return [$todos, $todos ? [] : $elegidos->pluck('id')->all()];
    }

    private function limite(mixed $limite): ?int
    {
        return $limite === null || $limite === '' || (int) $limite === 0 ? null : (int) $limite;
    }
}
