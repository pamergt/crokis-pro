<?php

namespace App\Services\Taller\Onboarding;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * El paso «Datos del taller»: nombre, dirección, cobertura, teléfono, horario
 * en texto libre y logo.
 *
 * Quien llama ya comprobó `taller.editar` y validó los datos. El mapa del
 * diseño es solo ilustrativo: no hay proveedor de mapas, así que la
 * dirección no se geocodifica.
 */
final class DatosDelTallerDeAlta
{
    /** Opciones de «Cobertura de entrega» del diseño, sobre los radios que admite la tabla. */
    public const COBERTURAS = [
        '5' => 'Hasta 5 km a la redonda',
        '15' => 'Hasta 15 km a la redonda',
        'ciudad' => 'Toda la ciudad',
        'pais' => 'Todo el país (por encomienda)',
    ];

    private const DISCO_DE_LOGOS = 'public';

    /** Cómo se llama cada dato en el detalle de la bitácora. */
    private const ETIQUETAS = [
        'nombre' => 'nombre',
        'direccion' => 'dirección',
        'radio_entrega' => 'cobertura de entrega',
        'telefono' => 'teléfono',
        'horario_texto' => 'horario',
        'logo_ruta' => 'logo',
    ];

    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * Las opciones de cobertura; si el taller ya tiene un radio que el diseño
     * no ofrece (lo puso el equipo de Crokis), se conserva como opción.
     *
     * @return array<string, string>
     */
    public static function coberturasPara(Taller $taller): array
    {
        $actual = $taller->radio_entrega;

        if ($actual === null || isset(self::COBERTURAS[$actual])) {
            return self::COBERTURAS;
        }

        return [...self::COBERTURAS, $actual => Taller::RADIOS_ENTREGA[$actual] ?? $actual];
    }

    /**
     * Guarda solo las claves que vienen en `$datos`: la pantalla manda todas al
     * continuar y solo las válidas al salir a medio paso.
     *
     * @param  array{nombre?: string, direccion?: string, radio_entrega?: string|null, telefono?: string, horario_texto?: string}  $datos
     * @return bool si cambió algo
     */
    public function guardar(Taller $taller, array $datos, ?UploadedFile $logo, Usuario $actor): bool
    {
        $logoAnterior = $taller->logo_ruta;
        $logoNuevo = $logo?->storePublicly("talleres/{$taller->uuid}", ['disk' => self::DISCO_DE_LOGOS]);

        if ($logo !== null && ! is_string($logoNuevo)) {
            throw new RuntimeException('No se pudo guardar el logo del taller.');
        }

        try {
            $cambios = DB::transaction(function () use ($taller, $datos, $logoNuevo, $actor): array {
                $taller->forceFill($this->campos($datos, $logoNuevo));

                $cambios = array_keys($taller->getDirty());
                $taller->save();

                if ($cambios !== []) {
                    $this->bitacora->registrar(
                        Bitacora::CATEGORIA_TALLER,
                        'taller.perfil_actualizado',
                        'Completó los datos del taller en el asistente de alta',
                        'Cambió: '.implode(', ', array_map(static fn (string $campo): string => self::ETIQUETAS[$campo] ?? $campo, $cambios)),
                        sujeto: $taller,
                        actor: $actor,
                        tallerId: $taller->getKey(),
                    );
                }

                return $cambios;
            });
        } catch (Throwable $error) {
            if ($logoNuevo !== null) {
                Storage::disk(self::DISCO_DE_LOGOS)->delete($logoNuevo);
            }

            throw $error;
        }

        if ($logoNuevo !== null && $logoAnterior !== null) {
            Storage::disk(self::DISCO_DE_LOGOS)->delete($logoAnterior);
        }

        return $cambios !== [];
    }

    /**
     * Las columnas del taller que corresponden a lo que se mandó.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function campos(array $datos, ?string $logoNuevo): array
    {
        $campos = [];

        if (isset($datos['nombre'])) {
            $campos['nombre'] = $datos['nombre'];
        }

        if (array_key_exists('direccion', $datos)) {
            $campos['direccion'] = self::textoONulo($datos['direccion']);
        }

        if (array_key_exists('radio_entrega', $datos)) {
            $campos['radio_entrega'] = $datos['radio_entrega'];
        }

        if (isset($datos['telefono'])) {
            $campos['telefono'] = self::telefono($datos['telefono']);
        }

        if (array_key_exists('horario_texto', $datos)) {
            $campos['horario_texto'] = self::textoONulo($datos['horario_texto']);
        }

        if ($logoNuevo !== null) {
            $campos['logo_ruta'] = $logoNuevo;
        }

        return $campos;
    }

    /**
     * Teléfono de Guatemala como «5512 8890», sin prefijo de país.
     */
    public static function telefono(?string $valor): ?string
    {
        $digitos = substr((string) preg_replace('/\D/', '', (string) $valor), -8);

        return strlen($digitos) === 8 ? substr($digitos, 0, 4).' '.substr($digitos, 4) : null;
    }

    private static function textoONulo(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' ? null : $texto;
    }
}
