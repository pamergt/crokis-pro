<?php

namespace App\Services\Plataforma\Configuracion;

use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Cambia los ajustes globales desde el panel: guarda solo lo que cambió y deja
 * una entrada en la bitácora. Quien llama ya comprobó `admin.configuracion.gestionar`
 * y validó los datos.
 */
final class GestorDeAjustes
{
    private const DISCO_LOGO = 'public';

    private const ETIQUETAS = [
        Ajustes::NOMBRE_PLATAFORMA => 'nombre de la plataforma',
        Ajustes::TELEFONO_SOPORTE => 'teléfono de soporte',
        Ajustes::CORREO_GENERAL => 'correo general',
        Ajustes::CORREO_SOPORTE => 'correo de soporte',
        Ajustes::LOGO_RUTA => 'logo',
        Ajustes::REMITENTE_NOMBRE => 'nombre del remitente',
        Ajustes::REMITENTE_CORREO => 'correo del remitente',
        Ajustes::RAZON_SOCIAL => 'razón social',
        Ajustes::NIT => 'NIT',
        Ajustes::DIRECCION_FISCAL => 'dirección fiscal',
        Ajustes::INSTRUCCIONES_DE_PAGO => 'instrucciones de pago',
        Ajustes::LEYENDA_DEL_COMPROBANTE => 'leyenda del comprobante',
    ];

    /** Los ajustes del grupo «Facturación y cobros»: dejan su propio evento en la bitácora. */
    private const FACTURACION = [
        Ajustes::RAZON_SOCIAL,
        Ajustes::NIT,
        Ajustes::DIRECCION_FISCAL,
        Ajustes::INSTRUCCIONES_DE_PAGO,
        Ajustes::LEYENDA_DEL_COMPROBANTE,
    ];

    /** Textos largos o libres: la bitácora dice que cambiaron, pero no guarda lo que decían. */
    private const SIN_VALOR_EN_BITACORA = [
        Ajustes::DIRECCION_FISCAL,
        Ajustes::INSTRUCCIONES_DE_PAGO,
        Ajustes::LEYENDA_DEL_COMPROBANTE,
    ];

    /** Lo que vale un ajuste mientras nadie lo escribió, para no contar como cambio guardarlo igual. */
    private const POR_DEFECTO = [
        Ajustes::LEYENDA_DEL_COMPROBANTE => Ajustes::LEYENDA_POR_DEFECTO,
    ];

    public function __construct(
        private readonly Ajustes $ajustes,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Configuración → General: datos de Crokis, datos de facturación y cobros y, si viene, el
     * logo nuevo. Todo se aplica junto o nada, y cada grupo deja su propia entrada en la bitácora.
     *
     * @param  array<string, string>  $datos  ajuste → valor nuevo: nombre, teléfono y correos de Crokis y los cinco de facturación
     * @return list<string> lo que cambió, en palabras («correo de soporte»)
     */
    public function guardarGeneral(array $datos, ?UploadedFile $logo, Usuario $actor): array
    {
        $anterior = $this->ajustes->get(Ajustes::LOGO_RUTA);
        $nuevo = $logo?->storePublicly('plataforma', ['disk' => self::DISCO_LOGO]);

        if ($logo !== null && ! is_string($nuevo)) {
            throw new RuntimeException('No se pudo guardar el logo de la plataforma.');
        }

        $facturacion = array_intersect_key($datos, array_flip(self::FACTURACION));
        $general = array_diff_key($datos, $facturacion);

        try {
            $cambios = DB::transaction(fn (): array => [
                ...$this->aplicar(
                    [...$general, ...($nuevo !== null ? [Ajustes::LOGO_RUTA => $nuevo] : [])],
                    'configuracion.general',
                    'Cambió la configuración general de la plataforma',
                    $actor,
                ),
                ...$this->aplicar(
                    $facturacion,
                    'configuracion.facturacion',
                    'Cambió los datos de facturación y cobros de la plataforma',
                    $actor,
                ),
            ]);
        } catch (Throwable $error) {
            if ($nuevo !== null) {
                Storage::disk(self::DISCO_LOGO)->delete($nuevo);
            }

            throw $error;
        }

        if ($nuevo !== null && is_string($anterior)) {
            Storage::disk(self::DISCO_LOGO)->delete($anterior);
        }

        return $cambios;
    }

    /**
     * Configuración → Correos: el remitente con el que salen todos los correos.
     *
     * @param  array{remitente_nombre: string, remitente_correo: string}  $datos
     * @return list<string>
     */
    public function guardarRemitente(array $datos, Usuario $actor): array
    {
        return $this->aplicar($datos, 'configuracion.correos', 'Cambió el remitente de los correos del sistema', $actor);
    }

    /**
     * @param  array<string, string>  $nuevos
     * @return list<string>
     */
    private function aplicar(array $nuevos, string $evento, string $descripcion, Usuario $actor): array
    {
        $actuales = $this->ajustes->todos();
        $cambios = array_filter(
            $nuevos,
            static fn (string $valor, string $clave): bool => (string) ($actuales[$clave] ?? self::POR_DEFECTO[$clave] ?? '') !== $valor,
            ARRAY_FILTER_USE_BOTH,
        );

        if ($cambios === []) {
            return [];
        }

        $etiquetas = array_map(static fn (string $clave): string => self::ETIQUETAS[$clave], array_keys($cambios));

        $conValor = array_diff_key($cambios, array_flip(self::SIN_VALOR_EN_BITACORA));

        DB::transaction(function () use ($cambios, $conValor, $actuales, $evento, $descripcion, $etiquetas, $actor): void {
            $this->ajustes->escribir($cambios);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_INTERNO,
                $evento,
                $descripcion,
                'Cambió: '.implode(', ', $etiquetas).'.',
                datos: [
                    'campos' => array_keys($cambios),
                    'antes' => array_intersect_key($actuales, $conValor),
                    'despues' => $conValor,
                ],
                actor: $actor,
            );
        });

        return $etiquetas;
    }
}
