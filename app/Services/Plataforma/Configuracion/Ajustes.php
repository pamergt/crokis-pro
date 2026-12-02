<?php

namespace App\Services\Plataforma\Configuracion;

use App\Models\Plataforma\Ajuste;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ajustes globales de la plataforma (`plataforma.ajustes`), con lectura en
 * caché que se invalida al escribir. Cualquier módulo los puede leer:
 *
 *     app(Ajustes::class)->get('correo_soporte', config('crokis.soporte.correo'))
 *
 * Quien cambia los ajustes desde el panel es `GestorDeAjustes`; esta clase
 * no decide permisos ni deja bitácora.
 */
final class Ajustes
{
    public const NOMBRE_PLATAFORMA = 'nombre_plataforma';

    public const TELEFONO_SOPORTE = 'telefono_soporte';

    public const CORREO_GENERAL = 'correo_general';

    public const CORREO_SOPORTE = 'correo_soporte';

    public const LOGO_RUTA = 'logo_ruta';

    public const REMITENTE_NOMBRE = 'remitente_nombre';

    public const REMITENTE_CORREO = 'remitente_correo';

    public const RAZON_SOCIAL = 'razon_social';

    public const NIT = 'nit';

    public const DIRECCION_FISCAL = 'direccion_fiscal';

    /** Cómo se le paga a Crokis (banco, cuenta, a nombre de…): texto plano con saltos de línea. */
    public const INSTRUCCIONES_DE_PAGO = 'instrucciones_de_pago';

    /** Lo que dice al pie el comprobante de cobro; sin ajuste, vale {@see self::LEYENDA_POR_DEFECTO}. */
    public const LEYENDA_DEL_COMPROBANTE = 'leyenda_del_comprobante';

    public const LEYENDA_POR_DEFECTO = 'Comprobante de cobro. No es una factura electrónica (FEL); la factura se emite por separado.';

    private const CLAVE_DE_CACHE = 'plataforma.ajustes';

    /** Segundos que dura la caché si nadie la invalida (por ejemplo, un cambio hecho desde la consola). */
    private const SEGUNDOS_DE_CACHE = 600;

    /**
     * El valor del ajuste, o `$porDefecto` si no existe o está vacío.
     */
    public function get(string $clave, mixed $porDefecto = null): mixed
    {
        $valor = $this->todos()[$clave] ?? null;

        return $valor === null || $valor === '' ? $porDefecto : $valor;
    }

    /**
     * @return array<string, mixed> clave → valor
     */
    public function todos(): array
    {
        return Cache::remember(
            self::CLAVE_DE_CACHE,
            self::SEGUNDOS_DE_CACHE,
            static fn (): array => Ajuste::query()->pluck('valor', 'clave')->all(),
        );
    }

    /**
     * Escribe los ajustes y vacía la caché cuando la transacción termina.
     *
     * @param  array<string, mixed>  $valores  clave → valor nuevo
     */
    public function escribir(array $valores): void
    {
        DB::transaction(function () use ($valores): void {
            foreach ($valores as $clave => $valor) {
                Ajuste::query()->updateOrCreate(['clave' => $clave], ['valor' => $valor]);
            }

            DB::afterCommit(static fn () => Cache::forget(self::CLAVE_DE_CACHE));
        });
    }
}
