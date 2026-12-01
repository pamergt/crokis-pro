<?php

namespace App\Services\Taller\Onboarding;

use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * El paso «Verificación»: el documento (patente de comercio o RTU) con el que
 * el equipo de Crokis verifica el taller.
 *
 * El archivo va al disco privado, nunca al público, y queda `pendiente` hasta
 * que el equipo lo revise desde el panel de administración. Mientras está en
 * revisión o ya fue verificado, el taller no lo puede quitar ni cambiar.
 *
 * Quien llama ya comprobó `taller.editar` y validó el archivo.
 */
final class VerificacionDelAsistente
{
    public const MAXIMO_EN_KB = 10_240;

    public const EXTENSIONES = ['pdf', 'png', 'jpg', 'jpeg'];

    private const DISCO = 'local';

    private const ESTADOS = [
        'pendiente' => 'listo para revisión',
        'en_revision' => 'en revisión',
        'verificado' => 'verificado',
    ];

    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * El documento que el taller ya mandó, si mandó uno.
     *
     * @return array{nombre: string, tamano: string, estado: string, quitable: bool}|null
     */
    public function documento(Taller $taller): ?array
    {
        $ruta = $taller->verificacion_documento_ruta;

        if ($ruta === null) {
            return null;
        }

        return [
            'nombre' => (string) $taller->verificacion_documento_nombre,
            'tamano' => Storage::disk(self::DISCO)->exists($ruta) ? self::tamano(Storage::disk(self::DISCO)->size($ruta)) : '',
            'estado' => self::ESTADOS[$taller->verificacion_estado] ?? self::ESTADOS['pendiente'],
            'quitable' => $taller->verificacion_estado === 'pendiente',
        ];
    }

    /**
     * @throws ValidationException Si el documento ya está en revisión o verificado.
     */
    public function guardar(Taller $taller, UploadedFile $archivo, Usuario $actor): void
    {
        $this->exigirQuePuedaCambiar($taller);

        $anterior = $taller->verificacion_documento_ruta;
        $ruta = $archivo->store("talleres/{$taller->uuid}/verificacion", ['disk' => self::DISCO]);

        if (! is_string($ruta)) {
            throw new RuntimeException('No se pudo guardar el documento de verificación.');
        }

        try {
            DB::transaction(function () use ($taller, $archivo, $ruta, $actor): void {
                $taller->forceFill([
                    'verificacion_documento_ruta' => $ruta,
                    'verificacion_documento_nombre' => Str::limit(basename($archivo->getClientOriginalName()), 150, ''),
                    'verificacion_estado' => 'pendiente',
                    'verificacion_enviada_at' => now(),
                ])->save();

                $this->bitacora->registrar(
                    Bitacora::CATEGORIA_TALLER,
                    'taller.verificacion_enviada',
                    'Envió el documento para verificar el taller',
                    'Pendiente de revisión por el equipo de Crokis',
                    sujeto: $taller,
                    actor: $actor,
                    tallerId: $taller->getKey(),
                );
            });
        } catch (Throwable $error) {
            Storage::disk(self::DISCO)->delete($ruta);

            throw $error;
        }

        if ($anterior !== null) {
            Storage::disk(self::DISCO)->delete($anterior);
        }
    }

    /**
     * @throws ValidationException Si el documento ya está en revisión o verificado.
     */
    public function quitar(Taller $taller, Usuario $actor): void
    {
        $this->exigirQuePuedaCambiar($taller);

        $ruta = $taller->verificacion_documento_ruta;

        if ($ruta === null) {
            return;
        }

        DB::transaction(function () use ($taller, $actor): void {
            $taller->forceFill([
                'verificacion_documento_ruta' => null,
                'verificacion_documento_nombre' => null,
                'verificacion_estado' => null,
                'verificacion_enviada_at' => null,
            ])->save();

            $this->bitacora->registrar(
                Bitacora::CATEGORIA_TALLER,
                'taller.verificacion_retirada',
                'Quitó el documento de verificación del taller',
                sujeto: $taller,
                actor: $actor,
                tallerId: $taller->getKey(),
            );
        });

        Storage::disk(self::DISCO)->delete($ruta);
    }

    /**
     * @throws ValidationException
     */
    private function exigirQuePuedaCambiar(Taller $taller): void
    {
        if (in_array($taller->verificacion_estado, ['en_revision', 'verificado'], true)) {
            throw ValidationException::withMessages([
                'documento' => 'Tu documento ya lo está revisando el equipo de Crokis, así que no se puede cambiar.',
            ]);
        }
    }

    /**
     * «1.8 MB», «845 KB».
     */
    private static function tamano(int $bytes): string
    {
        return $bytes >= 1_048_576
            ? number_format($bytes / 1_048_576, 1, '.', '').' MB'
            : number_format(max(1, intdiv($bytes, 1024)), 0, '.', '').' KB';
    }
}
