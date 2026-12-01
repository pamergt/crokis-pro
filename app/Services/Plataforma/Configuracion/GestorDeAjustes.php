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
    ];

    public function __construct(
        private readonly Ajustes $ajustes,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Configuración → General: datos de Crokis y, si viene, el logo nuevo.
     *
     * @param  array{nombre_plataforma: string, telefono_soporte: string, correo_general: string, correo_soporte: string}  $datos
     * @return list<string> lo que cambió, en palabras («correo de soporte»)
     */
    public function guardarGeneral(array $datos, ?UploadedFile $logo, Usuario $actor): array
    {
        $anterior = $this->ajustes->get(Ajustes::LOGO_RUTA);
        $nuevo = $logo?->storePublicly('plataforma', ['disk' => self::DISCO_LOGO]);

        if ($logo !== null && ! is_string($nuevo)) {
            throw new RuntimeException('No se pudo guardar el logo de la plataforma.');
        }

        try {
            $cambios = $this->aplicar(
                [...$datos, ...($nuevo !== null ? [Ajustes::LOGO_RUTA => $nuevo] : [])],
                'configuracion.general',
                'Cambió la configuración general de la plataforma',
                $actor,
            );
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
            static fn (string $valor, string $clave): bool => ($actuales[$clave] ?? null) !== $valor,
            ARRAY_FILTER_USE_BOTH,
        );

        if ($cambios === []) {
            return [];
        }

        $etiquetas = array_map(static fn (string $clave): string => self::ETIQUETAS[$clave], array_keys($cambios));

        DB::transaction(function () use ($cambios, $actuales, $evento, $descripcion, $etiquetas, $actor): void {
            $this->ajustes->escribir($cambios);

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_INTERNO,
                $evento,
                $descripcion,
                'Cambió: '.implode(', ', $etiquetas).'.',
                datos: [
                    'antes' => array_intersect_key($actuales, $cambios),
                    'despues' => $cambios,
                ],
                actor: $actor,
            );
        });

        return $etiquetas;
    }
}
