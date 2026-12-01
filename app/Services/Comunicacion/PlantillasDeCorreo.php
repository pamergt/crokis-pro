<?php

namespace App\Services\Comunicacion;

use App\Models\Comunicacion\EnvioCorreo;
use App\Models\Comunicacion\PlantillaCorreo;
use App\Services\Plataforma\Configuracion\Ajustes;
use Closure;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Textos de los correos del sistema, editables desde Configuración → Correos
 * (`comunicacion.plantillas_correo`).
 *
 * Quien manda un correo con plantilla pide el texto con `renderizar()`:
 *
 *     $texto = app(PlantillasDeCorreo::class)->renderizar('stock', [
 *         'nombre' => 'Paolo', 'taller' => 'Mono Branding', 'insumo' => 'Tinta blanca', 'existencia' => '3 galones',
 *     ]);
 *     // null → no hay plantilla activa: se usa el texto de siempre.
 *
 * Claves de plantilla y quién las consume:
 *  - `activacion`: invitación al dueño de un taller nuevo (InvitacionEnviada).
 *  - `invitacion`: invitación a una persona del equipo de un taller (InvitacionEnviada).
 *  - `recuperar`: recuperar la contraseña (RestablecerPassword).
 *  - `stock`, `entrega`, `soporte`: los módulos de Inventario, Pedidos y Soporte.
 * El código de verificación no tiene plantilla.
 */
final class PlantillasDeCorreo
{
    public function __construct(private readonly Ajustes $ajustes) {}

    /**
     * Asunto y cuerpo de la plantilla con las variables ya puestas. Cada valor
     * se escapa como HTML, para quien muestre el texto como HTML crudo; lo que no
     * es una variable declarada queda como está. Para armar un correo con
     * `MailMessage` usá `aplicar()`, que ya cuida lo que el mailer escapa por su cuenta.
     *
     * @param  array<string, scalar|null>  $variables  nombre sin llaves → valor (`['nombre' => 'Ana']`)
     * @return array{asunto: string, cuerpo: string}|null nulo si la plantilla no existe o está apagada
     */
    public function renderizar(string $clave, array $variables): ?array
    {
        $plantilla = $this->activa($clave);

        if ($plantilla === null) {
            return null;
        }

        return [
            'asunto' => $this->reemplazar($plantilla->asunto, $variables),
            'cuerpo' => $this->reemplazar($plantilla->cuerpo, $variables),
        ];
    }

    /**
     * Cambia cada `{variable}` por su valor escapado como HTML. Una sola pasada:
     * el valor puesto nunca se vuelve a interpretar como variable.
     *
     * @param  array<string, scalar|null>  $variables
     */
    public function reemplazar(string $texto, array $variables): string
    {
        return $this->sustituir($texto, $variables, static fn (string $valor): string => e($valor));
    }

    /**
     * Lo mismo con los valores tal cual: para el asunto de un correo, que es texto
     * plano y no se escapa.
     *
     * @param  array<string, scalar|null>  $variables
     */
    public function reemplazarEnTexto(string $texto, array $variables): string
    {
        return $this->sustituir($texto, $variables, static fn (string $valor): string => $valor);
    }

    /**
     * Lo mismo para una línea del cuerpo de un `MailMessage`, que el mailer escapa
     * como HTML y lee como Markdown: acá los valores quedan sin HTML (no se
     * escapa dos veces) y con el Markdown neutralizado, para que el nombre de un
     * taller como «[Entrá acá](https://…)» no se vuelva un enlace del correo.
     *
     * @param  array<string, scalar|null>  $variables
     */
    public function reemplazarEnCorreo(string $texto, array $variables): string
    {
        return $this->sustituir($texto, $variables, static fn (string $valor): string => (string) preg_replace('/([\\\\`*_{}\[\]()#!|~])/', '\\\\$1', $valor));
    }

    /**
     * Las variables que usa el texto y la plantilla no declara.
     *
     * @param  list<string>  $declaradas  con llaves, como se guardan (`{nombre}`)
     * @return list<string>
     */
    public function variablesNoDeclaradas(string $texto, array $declaradas): array
    {
        preg_match_all('/\{[A-Za-z_]+\}/', $texto, $usadas);

        return array_values(array_diff(array_unique($usadas[0]), $declaradas));
    }

    /**
     * Pone el texto de la plantilla en el mensaje: asunto, saludo (si el cuerpo
     * empieza con «Hola …,», eso es el saludo y el resto sigue con mayúscula) y un
     * párrafo por cada línea del cuerpo. Quien llama agrega después el botón.
     *
     * @param  array<string, scalar|null>  $variables
     * @return bool falso si no hay plantilla activa: el mensaje queda como estaba
     */
    public function aplicar(MailMessage $mensaje, string $clave, array $variables): bool
    {
        $plantilla = $this->activa($clave);

        if ($plantilla === null) {
            return false;
        }

        $cuerpo = trim($this->reemplazarEnCorreo($plantilla->cuerpo, $variables));

        if (preg_match('/^(Hola[^,\r\n]*,)\s*(.*)$/su', $cuerpo, $partes) === 1) {
            $mensaje->greeting($partes[1]);
            $cuerpo = Str::ucfirst($partes[2]);
        }

        $mensaje->subject($this->reemplazarEnTexto($plantilla->asunto, $variables));

        foreach (preg_split('/\R+/', trim($cuerpo)) ?: [] as $parrafo) {
            $mensaje->line($parrafo);
        }

        return true;
    }

    /**
     * El remitente que se eligió en Configuración → Correos. Sin ajuste, sale el del servidor de correo.
     */
    public function conRemitente(MailMessage $mensaje): MailMessage
    {
        $correo = $this->ajustes->get(Ajustes::REMITENTE_CORREO);

        if (is_string($correo)) {
            $mensaje->from($correo, (string) $this->ajustes->get(Ajustes::REMITENTE_NOMBRE, config('mail.from.name')));
        }

        return $mensaje;
    }

    /**
     * Deja una fila en el registro de envíos. La plantilla se enlaza por su clave, si existe.
     */
    public function registrarEnvio(string $clave, string $destinatario, ?int $tallerId = null, bool $prueba = false): void
    {
        EnvioCorreo::query()->create([
            'plantilla_id' => PlantillaCorreo::query()->where('clave', $clave)->value('id'),
            'clave' => $clave,
            'taller_id' => $tallerId,
            'destinatario' => $destinatario,
            'estado' => 'enviado',
            'es_prueba' => $prueba,
        ]);
    }

    private function activa(string $clave): ?PlantillaCorreo
    {
        return PlantillaCorreo::query()->where('clave', $clave)->where('activo', true)->first();
    }

    /**
     * @param  array<string, scalar|null>  $variables
     * @param  Closure(string): string  $escapar
     */
    private function sustituir(string $texto, array $variables, Closure $escapar): string
    {
        $pares = [];

        foreach ($variables as $nombre => $valor) {
            $pares['{'.trim((string) $nombre, '{}').'}'] = $escapar((string) $valor);
        }

        return strtr($texto, $pares);
    }
}
