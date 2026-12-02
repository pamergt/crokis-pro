<?php

namespace App\Services\Plataforma\Planes;

use App\Enums\EstadoDeCupon;
use App\Models\Plataforma\Cupon;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Si un código de cupón se puede usar hoy en un plan. Lo piden los talleres al
 * solicitar un cambio de plan: el cupón tiene que existir, estar activo, vigente
 * por fechas, tener usos disponibles y aplicar a ese plan.
 *
 * Una solicitud abierta reserva un uso (se consume al confirmar el pago), así
 * el límite del cupón no se sobrepasa aunque lleguen varias solicitudes juntas.
 * Los errores salen bajo el campo `cupon`, con el motivo en claro.
 */
final class ValidadorDeCupones
{
    public function __construct(private readonly ContextoTaller $contexto) {}

    /**
     * El código tal como se guarda: sin espacios y en mayúsculas.
     */
    public static function normalizar(string $codigo): string
    {
        return Str::upper(preg_replace('/\s+/u', '', mb_substr(trim($codigo), 0, 60)) ?? '');
    }

    /**
     * @param  bool  $bloquear  bloquea la fila del cupón hasta el final de la transacción en curso
     *
     * @throws ValidationException
     */
    public function paraPlan(string $codigo, Plan $plan, bool $bloquear = false, ?Carbon $hoy = null): Cupon
    {
        $hoy ??= today();
        $codigo = self::normalizar($codigo);

        if ($codigo === '') {
            throw $this->error('Escribí el código del cupón.');
        }

        $cupon = preg_match('/^[A-Z0-9]{4,40}$/', $codigo) === 1
            ? Cupon::query()->where('codigo', $codigo)->when($bloquear, fn ($consulta) => $consulta->lockForUpdate())->first()
            : null;

        if ($cupon === null) {
            throw $this->error('Ese cupón no existe. Revisá que esté bien escrito.');
        }

        match ($cupon->estado($hoy)) {
            EstadoDeCupon::Vencido => throw $this->error('Ese cupón venció el '.$cupon->valido_hasta->isoFormat('D [de] MMMM [de] YYYY').'.'),
            EstadoDeCupon::Agotado => throw $this->error('Ese cupón ya no tiene usos disponibles.'),
            EstadoDeCupon::Pausado => throw $this->error('Ese cupón no está activo.'),
            EstadoDeCupon::Activo => null,
        };

        if ($cupon->valido_desde->gt($hoy)) {
            throw $this->error('Ese cupón todavía no está vigente: empieza el '.$cupon->valido_desde->isoFormat('D [de] MMMM [de] YYYY').'.');
        }

        if ($cupon->limite_usos !== null && $cupon->usos + $this->reservados($cupon) >= $cupon->limite_usos) {
            throw $this->error('Ese cupón ya no tiene usos disponibles.');
        }

        if (! $cupon->aplicaA($plan)) {
            throw $this->error("Ese cupón no aplica al plan {$plan->nombre}.");
        }

        return $cupon;
    }

    /**
     * Solicitudes abiertas de cualquier taller que ya cuentan con este cupón.
     * Es un conteo de toda la plataforma, por eso se lee con su ámbito.
     */
    private function reservados(Cupon $cupon): int
    {
        return $this->contexto->comoPlataforma(
            fn (): int => Suscripcion::query()->solicitudesAbiertas()->where('cupon_id', $cupon->getKey())->count(),
        );
    }

    private function error(string $mensaje): ValidationException
    {
        return ValidationException::withMessages(['cupon' => $mensaje]);
    }
}
