<?php

namespace App\Services\Plataforma\Planes;

use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La oferta comercial de la plataforma: «Gratis y Pro» (se cobra) o «Solo
 * Gratis» (nadie paga todavía). Vive en `plataforma.ajustes`, clave `oferta`.
 *
 * Con «Solo Gratis» no hay cupones que crear ni suscripciones de pago que
 * asignar. Cambiarla es una acción de Super-admin (`admin.planes.gestionar`,
 * que comprueba quien llama) y queda en la bitácora.
 */
final class OfertaDePlanes
{
    public const CLAVE = 'oferta';

    public const GRATIS_Y_PRO = 'gratis_y_pro';

    public const SOLO_GRATIS = 'solo_gratis';

    /** @var array<string, string> */
    public const OFERTAS = [
        self::GRATIS_Y_PRO => 'Gratis y Pro',
        self::SOLO_GRATIS => 'Solo Gratis',
    ];

    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * Sin ajuste guardado se cobra: es lo que hace la plataforma por defecto.
     */
    public function actual(): string
    {
        $guardada = DB::table('plataforma.ajustes')->where('clave', self::CLAVE)->value('valor');
        $oferta = is_string($guardada) ? json_decode($guardada, true) : null;

        return is_string($oferta) && isset(self::OFERTAS[$oferta]) ? $oferta : self::GRATIS_Y_PRO;
    }

    public function soloGratis(): bool
    {
        return $this->actual() === self::SOLO_GRATIS;
    }

    /**
     * @throws ValidationException si la oferta no existe
     */
    public function cambiar(string $oferta, Usuario $actor): void
    {
        if (! isset(self::OFERTAS[$oferta])) {
            throw ValidationException::withMessages(['oferta' => 'Esa oferta no existe.']);
        }

        DB::transaction(function () use ($oferta, $actor): void {
            $anterior = $this->actual();

            if ($anterior === $oferta) {
                return;
            }

            DB::table('plataforma.ajustes')->upsert(
                [['clave' => self::CLAVE, 'valor' => json_encode($oferta), 'created_at' => now(), 'updated_at' => now()]],
                ['clave'],
                ['valor', 'updated_at'],
            );

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_PLAN,
                'plan.oferta_cambiada',
                'Cambió la oferta de planes a «'.self::OFERTAS[$oferta].'»',
                datos: ['antes' => $anterior, 'despues' => $oferta],
                actor: $actor,
            );
        });
    }
}
