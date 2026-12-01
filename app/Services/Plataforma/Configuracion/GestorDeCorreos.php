<?php

namespace App\Services\Plataforma\Configuracion;

use App\Models\Comunicacion\PlantillaCorreo;
use App\Models\Seguridad\Usuario;
use App\Notifications\Plataforma\CorreoDePrueba;
use App\Services\Auditoria\Bitacora;
use App\Services\Comunicacion\PlantillasDeCorreo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Edita las plantillas de correo del sistema y manda las pruebas. Quien llama
 * ya comprobó `admin.configuracion.gestionar` y validó asunto y cuerpo.
 */
final class GestorDeCorreos
{
    /** Pruebas que puede mandar una persona por minuto. */
    private const PRUEBAS_POR_MINUTO = 5;

    /** Qué pone cada variable en un correo de prueba (las que no están salen como «ejemplo»). */
    private const EJEMPLOS = [
        'taller' => 'Mono Branding',
        'invitador' => 'Marta',
        'rol' => 'Ventas',
        'insumo' => 'Tinta blanca plastisol',
        'existencia' => '3 galones',
        'pedido' => 'PD-1042',
        'cliente' => 'Ana Gómez',
        'ticket' => '482',
        'respuesta' => 'Ya revisamos tu caso y lo dejamos resuelto.',
    ];

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly PlantillasDeCorreo $plantillas,
    ) {}

    /**
     * Guarda lo que cambió en cada plantilla: asunto, cuerpo y si está activa.
     *
     * @param  array<string, array{asunto: string, cuerpo: string, activo: bool}>  $cambios  clave → texto y estado nuevos
     * @return int cuántas plantillas cambiaron
     *
     * @throws ValidationException si se intenta apagar un correo crítico
     */
    public function guardar(array $cambios, Usuario $actor): int
    {
        return DB::transaction(function () use ($cambios, $actor): int {
            $cantidad = 0;

            foreach (PlantillaCorreo::query()->whereIn('clave', array_keys($cambios))->orderBy('id')->lockForUpdate()->get() as $plantilla) {
                $nuevo = $cambios[$plantilla->clave];

                if ($plantilla->critico && ! $nuevo['activo']) {
                    throw ValidationException::withMessages(["plantillas.{$plantilla->clave}.activo" => 'Ese correo es parte del acceso a la cuenta y no se puede apagar.']);
                }

                $partes = $this->diferencias($plantilla, $nuevo);

                if ($partes === []) {
                    continue;
                }

                $antes = $plantilla->only(['asunto', 'cuerpo', 'activo']);

                $plantilla->forceFill($nuevo)->save();

                $this->bitacora->registrar(
                    Bitacora::CATEGORIA_INTERNO,
                    'configuracion.correo',
                    "Cambió el correo «{$plantilla->nombre}»",
                    'Cambió: '.implode(', ', $partes).'.',
                    sujeto: $plantilla,
                    datos: ['antes' => $antes, 'despues' => $nuevo],
                    actor: $actor,
                );

                $cantidad++;
            }

            return $cantidad;
        });
    }

    /**
     * Manda el correo, con datos de ejemplo, a la cuenta de quien lo pide. Usa el
     * asunto y el cuerpo que se le pasan (lo que se está editando), no lo guardado.
     *
     * @throws ValidationException si pidió demasiadas pruebas seguidas
     */
    public function enviarPrueba(PlantillaCorreo $plantilla, string $asunto, string $cuerpo, Usuario $actor): void
    {
        $clave = "prueba-de-correo:{$actor->getKey()}";

        if (! RateLimiter::attempt($clave, self::PRUEBAS_POR_MINUTO, static fn (): bool => true, 60)) {
            throw ValidationException::withMessages(['prueba' => 'Mandaste varias pruebas seguidas. Esperá un minuto y volvé a probar.']);
        }

        $variables = $this->ejemplos($plantilla, $actor);

        $actor->notify(new CorreoDePrueba(
            $plantilla->clave,
            $this->plantillas->reemplazarEnTexto($asunto, $variables),
            $this->plantillas->reemplazarEnCorreo($cuerpo, $variables),
        ));
    }

    /**
     * Qué cambió entre lo guardado y lo nuevo, en palabras.
     *
     * @param  array{asunto: string, cuerpo: string, activo: bool}  $nuevo
     * @return list<string>
     */
    private function diferencias(PlantillaCorreo $plantilla, array $nuevo): array
    {
        return array_values(array_filter([
            $plantilla->asunto !== $nuevo['asunto'] ? 'el asunto' : null,
            $plantilla->cuerpo !== $nuevo['cuerpo'] ? 'el texto' : null,
            $plantilla->activo !== $nuevo['activo'] ? ($nuevo['activo'] ? 'lo volvió a activar' : 'lo apagó') : null,
        ]));
    }

    /**
     * @return array<string, string>
     */
    private function ejemplos(PlantillaCorreo $plantilla, Usuario $actor): array
    {
        $ejemplos = ['nombre' => $actor->primerNombre(), 'enlace' => route('acceso.ingresar'), 'fecha' => now()->addDays(2)->format('d/m/Y')] + self::EJEMPLOS;

        $variables = [];

        foreach ($plantilla->variables as $variable) {
            $nombre = trim($variable, '{}');
            $variables[$nombre] = $ejemplos[$nombre] ?? 'ejemplo';
        }

        return $variables;
    }
}
