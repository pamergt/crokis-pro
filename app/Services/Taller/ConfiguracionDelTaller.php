<?php

namespace App\Services\Taller;

use App\Models\Plataforma\Taller;
use App\Models\Plataforma\TallerHorario;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Configuración del taller: lee y guarda el perfil (con horarios y logo) y
 * las preferencias (con las plantillas de mensajes).
 *
 * Quien llama ya comprobó el permiso `taller.editar` y validó los datos;
 * acá cada guardado va en una transacción y deja su rastro en la bitácora.
 */
final class ConfiguracionDelTaller
{
    /** Zonas de cobertura que ofrece la pantalla; el taller marca las que cubre. */
    public const ZONAS_SUGERIDAS = ['Zona 1', 'Zona 4', 'Zona 9', 'Zona 10', 'Zona 11', 'Mixco', 'Villa Nueva', 'Antigua'];

    /** Valor guardado en `formato_fecha` (12 caracteres como máximo) → cómo se le muestra a la persona. */
    public const FORMATOS_FECHA = [
        'DD/MM/AAAA' => 'DD/MM/AAAA',
        'AAAA-MM-DD' => 'AAAA-MM-DD',
        'D MMM AAAA' => 'D de mmm de AAAA',
    ];

    public const FORMATOS_NUMERO = ['1,234.56', '1.234,56', '1 234.56'];

    /** Zona IANA → lugar. El desfase («GMT-6») se calcula, no se escribe a mano. */
    public const ZONAS_HORARIAS = [
        'America/Guatemala' => 'Guatemala',
        'America/Panama' => 'Panamá',
        'America/Chihuahua' => 'Chihuahua',
    ];

    /** Plantillas con las que arranca un taller que todavía no escribió las suyas: clave → [etiqueta, texto]. */
    public const PLANTILLAS_BASE = [
        'confirmado' => ['Pedido confirmado', 'Hola {cliente}, recibimos tu pedido {pedido} de {producto}. Lo tenemos programado para entregar el {fecha}. Cualquier cambio nos avisás.'],
        'produccion' => ['En producción', 'Hola {cliente}, tu pedido {pedido} ya entró a producción en {taller}. Seguimos con la fecha de entrega del {fecha}.'],
        'listo' => ['Listo para entrega', 'Hola {cliente}, tu pedido {pedido} ya está listo. Podés pasar a recogerlo a {taller} o decinos si preferís que lo llevemos.'],
        'saldo' => ['Recordatorio de saldo', 'Hola {cliente}, te recordamos que el pedido {pedido} tiene un saldo pendiente de {saldo}. Gracias por tu preferencia.'],
    ];

    private const DISCO_LOGOS = 'public';

    private const ETIQUETAS = [
        'nombre' => 'nombre',
        'descripcion' => 'descripción',
        'direccion' => 'dirección',
        'radio_entrega' => 'radio de entrega',
        'zonas_entrega' => 'zonas',
        'telefono' => 'teléfono',
        'whatsapp' => 'WhatsApp',
        'correo' => 'correo',
        'logo_ruta' => 'logo',
        'color_marca' => 'color de la marca',
        'iva_modo' => 'impuestos',
        'redondear_totales' => 'redondeo de totales',
        'formato_fecha' => 'formato de fecha',
        'formato_numero' => 'formato de número',
        'zona_horaria' => 'zona horaria',
    ];

    public function __construct(private readonly Bitacora $bitacora) {}

    // --- Lectura ------------------------------------------------------------

    /**
     * Los siete días de la semana, tenga o no fila el taller (sin fila = cerrado).
     *
     * @return array<int, array{abierto: bool, desde: string, hasta: string}>
     */
    public function horariosDe(Taller $taller): array
    {
        $guardados = $taller->horarios()->get()->keyBy('dia_semana');

        return collect(TallerHorario::DIAS)
            ->map(static function (string $nombre, int $dia) use ($guardados): array {
                $horario = $guardados->get($dia);

                return [
                    'abierto' => (bool) $horario?->abierto,
                    'desde' => self::horaCorta($horario?->desde),
                    'hasta' => self::horaCorta($horario?->hasta),
                ];
            })
            ->all();
    }

    /**
     * Zonas que se pueden marcar: las sugeridas más las que el taller ya tenga guardadas.
     *
     * @return list<string>
     */
    public function zonasDisponibles(Taller $taller): array
    {
        return array_values(array_unique([...self::ZONAS_SUGERIDAS, ...$taller->zonas_entrega]));
    }

    /**
     * Plantillas del taller; las que todavía no personalizó salen con el texto base.
     *
     * @return array<string, array{etiqueta: string, texto: string}>
     */
    public function plantillasDe(Taller $taller): array
    {
        $plantillas = [];

        foreach (self::PLANTILLAS_BASE as $clave => [$etiqueta, $texto]) {
            $plantillas[$clave] = ['etiqueta' => $etiqueta, 'texto' => $texto];
        }

        foreach ($taller->plantillasMensaje()->orderBy('id')->get() as $plantilla) {
            $plantillas[$plantilla->clave] = ['etiqueta' => $plantilla->etiqueta, 'texto' => $plantilla->texto];
        }

        return $plantillas;
    }

    /**
     * Zonas horarias que se pueden elegir, con su desfase actual: «GMT-6 · Guatemala».
     *
     * @return array<string, string>
     */
    public function zonasHorarias(Taller $taller): array
    {
        $zonas = self::ZONAS_HORARIAS;

        // Una zona puesta desde el panel admin que no está en la lista se conserva.
        if (! array_key_exists($taller->zona_horaria, $zonas) && in_array($taller->zona_horaria, DateTimeZone::listIdentifiers(), true)) {
            $zonas[$taller->zona_horaria] = str_replace('_', ' ', basename($taller->zona_horaria));
        }

        return collect($zonas)
            ->map(static function (string $lugar, string $zona): string {
                $segundos = now($zona)->getOffset();
                $desfase = $segundos % 3600 === 0 ? sprintf('%+d', intdiv($segundos, 3600)) : now($zona)->format('P');

                return "GMT{$desfase} · {$lugar}";
            })
            ->all();
    }

    // --- Escritura ----------------------------------------------------------

    /**
     * Guarda identidad, color de la marca, ubicación, contacto, horarios y, si viene, el logo nuevo.
     *
     * `color_marca` llega ya validado como `#RRGGBB` (o nulo = el color de Crokis) y se guarda en mayúsculas.
     *
     * @param  array{nombre: string, descripcion: ?string, color_marca: ?string, direccion: ?string, radio_entrega: ?string, zonas_entrega: list<string>, telefono: ?string, whatsapp: ?string, correo: ?string}  $datos
     * @param  array<int, array{abierto: bool, desde: ?string, hasta: ?string}>  $horarios  día de la semana (1 = lunes) → horario
     * @return bool si cambió algo
     */
    public function guardarPerfil(Taller $taller, array $datos, array $horarios, ?UploadedFile $logo, Usuario $actor): bool
    {
        $logoAnterior = $taller->logo_ruta;
        $logoNuevo = $logo?->storePublicly("talleres/{$taller->uuid}", ['disk' => self::DISCO_LOGOS]);

        if ($logo !== null && ! is_string($logoNuevo)) {
            throw new RuntimeException('No se pudo guardar el logo del taller.');
        }

        try {
            $cambios = DB::transaction(function () use ($taller, $datos, $horarios, $logoNuevo, $actor): array {
                $taller->fill([
                    ...$datos,
                    'telefono' => self::telefono($datos['telefono']),
                    'whatsapp' => self::telefono($datos['whatsapp']),
                    'correo' => filled($datos['correo']) ? mb_strtolower(trim($datos['correo'])) : null,
                    'color_marca' => filled($datos['color_marca']) ? strtoupper($datos['color_marca']) : null,
                    'logo_ruta' => $logoNuevo ?? $taller->logo_ruta,
                ]);

                $cambios = $this->cambiosDe($taller);
                $taller->save();

                if ($this->guardarHorarios($taller, $horarios)) {
                    $cambios['horarios'] = ['antes' => null, 'despues' => $this->horariosDe($taller)];
                }

                $this->registrar($taller, $actor, 'taller.perfil_actualizado', 'Actualizó el perfil del taller', $cambios);

                return $cambios;
            });
        } catch (Throwable $error) {
            if ($logoNuevo !== null) {
                Storage::disk(self::DISCO_LOGOS)->delete($logoNuevo);
            }

            throw $error;
        }

        if ($logoNuevo !== null && $logoAnterior !== null) {
            Storage::disk(self::DISCO_LOGOS)->delete($logoAnterior);
        }

        return $cambios !== [];
    }

    /**
     * Guarda impuestos, formatos, zona horaria y los textos de las plantillas.
     *
     * @param  array{iva_modo: string, redondear_totales: bool, formato_fecha: string, formato_numero: string, zona_horaria: string}  $datos
     * @param  array<string, string>  $plantillas  clave → texto
     * @return bool si cambió algo
     */
    public function guardarPreferencias(Taller $taller, array $datos, array $plantillas, Usuario $actor): bool
    {
        return DB::transaction(function () use ($taller, $datos, $plantillas, $actor): bool {
            $taller->fill($datos);

            $cambios = $this->cambiosDe($taller);
            $taller->save();

            $vigentes = $this->plantillasDe($taller);
            $editadas = [];

            foreach ($plantillas as $clave => $texto) {
                $texto = trim($texto);

                if (! isset($vigentes[$clave]) || $vigentes[$clave]['texto'] === $texto) {
                    continue;
                }

                $taller->plantillasMensaje()->updateOrCreate(
                    ['clave' => $clave],
                    ['etiqueta' => $vigentes[$clave]['etiqueta'], 'texto' => $texto],
                );

                $editadas[] = $vigentes[$clave]['etiqueta'];
            }

            if ($editadas !== []) {
                $cambios['plantillas'] = ['antes' => null, 'despues' => $editadas];
            }

            $this->registrar($taller, $actor, 'taller.preferencias_actualizadas', 'Actualizó las preferencias del taller', $cambios);

            return $cambios !== [];
        });
    }

    // --- Piezas -------------------------------------------------------------

    /**
     * Valores antes y después de lo que está por guardarse en el taller.
     *
     * @return array<string, array{antes: mixed, despues: mixed}>
     */
    private function cambiosDe(Taller $taller): array
    {
        $cambios = [];

        foreach (array_keys($taller->getDirty()) as $campo) {
            $cambios[$campo] = ['antes' => $taller->getOriginal($campo), 'despues' => $taller->getAttribute($campo)];
        }

        return $cambios;
    }

    /**
     * @param  array<int, array{abierto: bool, desde: ?string, hasta: ?string}>  $horarios
     * @return bool si cambió algún día
     */
    private function guardarHorarios(Taller $taller, array $horarios): bool
    {
        $guardados = $taller->horarios()->get()->keyBy('dia_semana');
        $cambio = false;

        foreach (array_keys(TallerHorario::DIAS) as $dia) {
            $abierto = (bool) ($horarios[$dia]['abierto'] ?? false);
            $horario = $guardados->get($dia) ?? $taller->horarios()->make(['dia_semana' => $dia]);

            // Un día cerrado no guarda horas: así lo exige la restricción de la tabla.
            $horario->fill([
                'abierto' => $abierto,
                'desde' => $abierto ? $horarios[$dia]['desde'] : null,
                'hasta' => $abierto ? $horarios[$dia]['hasta'] : null,
            ]);

            $eraIgual = $horario->exists
                && $horario->getOriginal('abierto') === $abierto
                && self::horaCorta($horario->getOriginal('desde')) === self::horaCorta($horario->desde)
                && self::horaCorta($horario->getOriginal('hasta')) === self::horaCorta($horario->hasta);

            if (! $eraIgual) {
                $horario->save();
                $cambio = true;
            }
        }

        return $cambio;
    }

    /**
     * @param  array<string, array{antes: mixed, despues: mixed}>  $cambios
     */
    private function registrar(Taller $taller, Usuario $actor, string $evento, string $descripcion, array $cambios): void
    {
        if ($cambios === []) {
            return;
        }

        $campos = array_map(
            static fn (string $campo): string => self::ETIQUETAS[$campo] ?? str_replace('_', ' ', $campo),
            array_keys($cambios),
        );

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            $evento,
            $descripcion,
            'Cambió: '.implode(', ', $campos),
            sujeto: $taller,
            datos: $cambios,
            actor: $actor,
            tallerId: $taller->getKey(),
        );
    }

    /**
     * Teléfono de Guatemala como «2245 8890», sin prefijo de país.
     */
    private static function telefono(?string $valor): ?string
    {
        $digitos = substr((string) preg_replace('/\D/', '', (string) $valor), -8);

        return strlen($digitos) === 8 ? substr($digitos, 0, 4).' '.substr($digitos, 4) : null;
    }

    /**
     * «08:00:00» → «08:00», que es lo que entiende un `<input type="time">`.
     */
    private static function horaCorta(?string $hora): string
    {
        return $hora === null ? '' : substr($hora, 0, 5);
    }
}
