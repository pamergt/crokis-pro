<?php

namespace App\Services\Logistica;

use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Enums\ModoDeEnvio;
use App\Models\Logistica\Envio;
use App\Models\Logistica\EnvioHistorial;
use App\Models\Plataforma\Taller;
use App\Models\Plataforma\Transportista;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Services\Auditoria\Bitacora;
use App\Services\Pedidos\FlujoDelPedido;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de los envíos a domicilio. Quien llama ya comprobó el permiso
 * `entregas.gestionar`; acá se validan los datos, se mueven las fases y todo
 * cambio deja su línea en el historial del envío y en la bitácora.
 *
 * Las fases se mueven a mano y a cualquiera: lo único que se exige es que un
 * envío nacional tenga su número de guía desde «Guía generada». Al llegar a
 * «Entregado» se fija `entregado_at` en el envío y cierra el pedido
 * (FlujoDelPedido::cerrarPorEntrega), en la misma transacción.
 *
 * Un pedido a domicilio entra a Entregas al llegar a «Listo para entregar»;
 * su envío se abre al primer movimiento o guardado, en «Por empacar».
 */
final class GestorDeEnvios
{
    public const CATEGORIA_BITACORA = 'entrega';

    public const PAGAN = ['cliente' => 'Lo paga el cliente', 'taller' => 'Lo absorbe el taller'];

    private const MENSAJES = [
        'modo.required' => 'Elegí cómo sale el envío.',
        'modo.enum' => 'Elegí cómo sale el envío.',
        'transportista.required' => 'Elegí un transportista.',
        'transportista.max' => 'Elegí un transportista de la lista.',
        'mensajero.max' => 'El nombre no puede tener más de :max caracteres.',
        'guia.max' => 'La guía no puede tener más de :max caracteres.',
        'destino.required' => 'Escribí la dirección y el contacto de quien recibe.',
        'destino.max' => 'La dirección no puede tener más de :max caracteres.',
        'llegada.max' => 'Escribí la fecha como 18 sep o 18/09/2026.',
        'bultos.integer' => 'Escribí cuántos bultos son, en números enteros.',
        'bultos.min' => 'Tiene que haber al menos un bulto.',
        'bultos.max' => 'No pueden ser más de :max bultos.',
        'peso.numeric' => 'Escribí el peso en kilos, por ejemplo 32 o 4.5.',
        'peso.min' => 'El peso tiene que ser mayor que cero.',
        'peso.max' => 'Ese peso no se ve bien. Revisalo.',
        'costoCentavos.required' => 'El costo no es válido.',
        'costoCentavos.integer' => 'El costo no es válido.',
        'costoCentavos.min' => 'El costo no es válido.',
        'costoCentavos.max' => 'El costo no es válido.',
        'paga.required' => 'Elegí quién paga el envío.',
        'paga.in' => 'Elegí quién paga el envío.',
        'fase.required' => 'Elegí la fase del envío.',
        'fase.enum' => 'Elegí la fase del envío.',
    ];

    public function __construct(
        private readonly Bitacora $bitacora,
        private readonly FechasDeEnvio $fechas,
        private readonly FlujoDelPedido $flujo,
    ) {}

    /**
     * El pedido ya tiene envío, o es a domicilio y llegó a «Listo para entregar».
     */
    public function puedeTenerEnvio(Pedido $pedido): bool
    {
        return $this->envioDe($pedido) !== null || $this->esElegible($pedido);
    }

    public function envioDe(Pedido $pedido): ?Envio
    {
        return Envio::query()->where('pedido_id', $pedido->getKey())->first();
    }

    /**
     * «Ver envío» si ya hay guía, «Registrar guía» si no.
     */
    public function etiquetaDeAccion(Pedido $pedido): string
    {
        return $this->envioDe($pedido)?->tieneGuia() ? 'Ver envío' : 'Registrar guía';
    }

    /**
     * Transportistas que se ofrecen: los activos de la lista global y, si el
     * envío ya tenía uno que se apagó después, ese también (conserva su guía).
     *
     * @return Collection<int, Transportista>
     */
    public function transportistasDisponibles(?string $claveActual = null): Collection
    {
        return Transportista::query()
            ->where(static fn ($consulta) => $consulta->where('activo', true)->when(
                $claveActual !== null,
                static fn ($consulta) => $consulta->orWhere('clave', $claveActual),
            ))
            ->orderBy('orden')
            ->orderBy('id')
            ->get();
    }

    /**
     * Lo que muestra el formulario del envío: lo guardado o, si todavía no hay
     * envío, lo que se propone. Mismas claves que recibe `guardar()`.
     *
     * @return array{modo: string, transportista: string, mensajero: string, guia: string, destino: string, llegada: string, bultos: string, peso: string, costoCentavos: int, paga: string, fase: string}
     */
    public function valoresIniciales(Pedido $pedido, ?Envio $envio, bool $conCosto): array
    {
        $hoy = $this->ahora($pedido->taller_id);

        if ($envio === null) {
            $modo = ModoDeEnvio::Mensajero;

            return [
                'modo' => $modo->value,
                'transportista' => $this->transportistaPorDefecto($modo)->clave,
                'mensajero' => '',
                'guia' => '',
                'destino' => (string) $pedido->cliente->direccion,
                'llegada' => $this->fechas->paraCampo($pedido->fecha_entrega, $hoy),
                'bultos' => '',
                'peso' => '',
                'costoCentavos' => 0,
                'paga' => 'cliente',
                'fase' => FaseDeEnvio::PorEmpacar->value,
            ];
        }

        return [
            'modo' => $envio->modo->value,
            'transportista' => $envio->transportista->clave,
            'mensajero' => (string) $envio->mensajero_nombre,
            'guia' => (string) $envio->guia,
            'destino' => (string) ($envio->destino ?? $pedido->cliente->direccion),
            'llegada' => $envio->llegada_comprometida_el !== null ? $this->fechas->paraCampo($envio->llegada_comprometida_el, $hoy) : '',
            'bultos' => (string) $envio->bultos,
            'peso' => $envio->peso_kg !== null ? rtrim(rtrim($envio->peso_kg, '0'), '.') : '',
            // El costo solo viaja al navegador de quien puede verlo.
            'costoCentavos' => $conCosto ? (int) $envio->costo_centavos : 0,
            'paga' => $envio->paga,
            'fase' => $envio->fase->value,
        ];
    }

    /**
     * El transportista que se propone al elegir un modo: el de siempre para
     * ese modo si sigue activo y, si no, el primero de la lista.
     */
    public function transportistaPorDefecto(ModoDeEnvio $modo): Transportista
    {
        $activos = $this->transportistasDisponibles();

        return $activos->firstWhere('clave', $modo->claveDeTransportistaPorDefecto())
            ?? $activos->first()
            ?? throw ValidationException::withMessages(['transportista' => 'No hay transportistas disponibles. Pedile a Crokis que active uno.']);
    }

    /**
     * Mueve el envío a otra fase (arrastrando la tarjeta o eligiéndola). Si el
     * pedido todavía no tenía envío, lo abre.
     *
     * @throws ValidationException
     */
    public function mover(Pedido $pedido, FaseDeEnvio $fase, Usuario $actor, string $nota = 'Movido a mano en el tablero'): Envio
    {
        return DB::transaction(function () use ($pedido, $fase, $actor, $nota): Envio {
            $envio = $this->envioParaEscribir($pedido, $actor);

            if ($envio->fase === $fase) {
                return $envio;
            }

            if ($this->faltaGuia($envio->modo, $envio->guia, $fase)) {
                throw ValidationException::withMessages([
                    'guia' => "El envío de PD-{$pedido->numero} es nacional: poné su número de guía antes de pasarlo a «{$fase->etiqueta()}».",
                ]);
            }

            $this->cambiarFase($envio, $fase, $actor, $nota);

            return $envio;
        });
    }

    /**
     * Guarda lo que se llenó en el formulario del envío, fase incluida. Con
     * `$avisado` deja anotado además que se le mandó el WhatsApp al cliente
     * (un envío nacional necesita su guía para poder avisarle).
     *
     * @param  array<string, mixed>  $entrada  mismas claves que `valoresIniciales()`
     *
     * @throws ValidationException
     */
    public function guardar(Pedido $pedido, array $entrada, Usuario $actor, bool $avisado = false): Envio
    {
        $datos = $this->validar($entrada, $pedido, $avisado);

        return DB::transaction(function () use ($pedido, $datos, $actor, $avisado): Envio {
            $envio = $this->envioParaEscribir($pedido, $actor);
            $transportista = $this->transportistaElegido($datos['transportista'], $envio);
            $nacional = $datos['modo'] === ModoDeEnvio::Nacional;

            $envio->fill([
                'modo' => $datos['modo'],
                'transportista_id' => $transportista->getKey(),
                'guia' => $datos['guia'],
                'mensajero_nombre' => $nacional ? null : $datos['mensajero'],
                'destino' => $datos['destino'],
                'llegada_comprometida_el' => $datos['llegada'],
                'bultos' => $datos['bultos'],
                'peso_kg' => $datos['peso'],
                'costo_centavos' => $datos['costo'],
                'paga' => $datos['paga'],
            ]);

            if ($envio->isDirty()) {
                $envio->save();

                $this->bitacora->registrar(
                    self::CATEGORIA_BITACORA,
                    'entrega.envio',
                    "Actualizó los datos del envío de PD-{$pedido->numero}.",
                    "{$datos['modo']->etiqueta()} · {$transportista->nombre}",
                    $envio,
                    ['pedido' => $pedido->numero],
                    $actor,
                    $envio->taller_id,
                );
            }

            if ($datos['fase'] !== $envio->fase) {
                $this->cambiarFase($envio, $datos['fase'], $actor, 'Elegida en el envío');
            }

            if ($avisado) {
                $this->marcarAvisado($envio, $actor);
            }

            return $envio;
        });
    }

    /**
     * Deja anotado que se le mandó el WhatsApp al cliente.
     */
    private function marcarAvisado(Envio $envio, Usuario $actor): void
    {
        $envio->forceFill(['cliente_avisado_at' => now()])->save();

        $this->bitacora->registrar(
            self::CATEGORIA_BITACORA,
            'entrega.aviso',
            'Le avisó al cliente del envío por WhatsApp.',
            null,
            $envio,
            ['pedido_id' => $envio->pedido_id],
            $actor,
            $envio->taller_id,
        );
    }

    private function esElegible(Pedido $pedido): bool
    {
        return $pedido->forma_entrega === 'domicilio' && $pedido->estado === EstadoPedido::ListoParaEntregar;
    }

    /**
     * El envío del pedido, listo para escribirle. Se bloquea el pedido para
     * que dos movimientos a la vez no abran dos envíos. Va dentro de una transacción.
     *
     * @throws ValidationException
     */
    private function envioParaEscribir(Pedido $pedido, Usuario $actor): Envio
    {
        $pedido = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->firstOrFail();

        $envio = $this->envioDe($pedido);

        if ($envio !== null) {
            return $envio;
        }

        if ($pedido->forma_entrega !== 'domicilio') {
            throw ValidationException::withMessages(['pedido' => 'Este pedido lo recoge el cliente en el taller: no pasa por Entregas.']);
        }

        if ($pedido->estado !== EstadoPedido::ListoParaEntregar) {
            throw ValidationException::withMessages(['pedido' => 'Este pedido todavía no está listo para entregar.']);
        }

        return $this->abrir($pedido, $actor);
    }

    private function abrir(Pedido $pedido, Usuario $actor): Envio
    {
        $cliente = $pedido->cliente()->first();

        $envio = new Envio([
            'taller_id' => $pedido->taller_id,
            'pedido_id' => $pedido->getKey(),
            'modo' => ModoDeEnvio::Mensajero,
            'transportista_id' => $this->transportistaPorDefecto(ModoDeEnvio::Mensajero)->getKey(),
            'destino' => filled($cliente?->direccion) ? $cliente->direccion : null,
            'llegada_comprometida_el' => $pedido->fecha_entrega,
            'paga' => 'cliente',
        ]);
        $envio->forceFill(['fase' => FaseDeEnvio::PorEmpacar])->save();

        EnvioHistorial::query()->create([
            'taller_id' => $envio->taller_id,
            'envio_id' => $envio->getKey(),
            'fase_anterior' => null,
            'fase_nueva' => FaseDeEnvio::PorEmpacar,
            'nota' => 'Envío registrado',
            'usuario_id' => $actor->getKey(),
            'ocurrido_at' => now(),
        ]);

        $this->bitacora->registrar(
            self::CATEGORIA_BITACORA,
            'entrega.registrada',
            "Registró el envío de PD-{$pedido->numero}.",
            null,
            $envio,
            ['pedido' => $pedido->numero],
            $actor,
            $envio->taller_id,
        );

        return $envio;
    }

    /**
     * Cambia la fase, deja la línea del historial y la bitácora, y fija las
     * marcas de cierre: `entregado_at` al entregar, `cerrado_at` al cerrar.
     */
    private function cambiarFase(Envio $envio, FaseDeEnvio $nueva, Usuario $actor, string $nota): void
    {
        $anterior = $envio->fase;
        $ahora = now();

        // Una entrega confirmada cierra el pedido: no se deshace desde acá.
        if ($anterior === FaseDeEnvio::Entregado && $nueva !== FaseDeEnvio::Entregado) {
            throw ValidationException::withMessages([
                'fase' => 'Este envío ya se entregó y su pedido está cerrado: no se puede mover a otra fase.',
            ]);
        }

        $envio->forceFill([
            'fase' => $nueva,
            'entregado_at' => $nueva === FaseDeEnvio::Entregado ? $ahora : null,
            'cerrado_at' => $nueva->estaCerrada() ? $ahora : null,
        ])->save();

        EnvioHistorial::query()->create([
            'taller_id' => $envio->taller_id,
            'envio_id' => $envio->getKey(),
            'fase_anterior' => $anterior,
            'fase_nueva' => $nueva,
            'nota' => $nota,
            'usuario_id' => $actor->getKey(),
            'ocurrido_at' => $ahora,
        ]);

        // Entregado cierra el pedido, en la misma transacción: si el pedido no
        // está listo para cerrarse, la fase tampoco cambia.
        if ($nueva === FaseDeEnvio::Entregado) {
            $this->flujo->cerrarPorEntrega(Pedido::query()->findOrFail($envio->pedido_id), $actor);
        }

        $numero = Pedido::query()->whereKey($envio->pedido_id)->value('numero');

        $this->bitacora->registrar(
            self::CATEGORIA_BITACORA,
            'entrega.fase',
            "Pasó el envío de PD-{$numero} a «{$nueva->etiqueta()}».",
            "De «{$anterior->etiqueta()}» a «{$nueva->etiqueta()}». {$nota}",
            $envio,
            ['pedido' => $numero, 'fase_anterior' => $anterior->value, 'fase_nueva' => $nueva->value],
            $actor,
            $envio->taller_id,
        );
    }

    /**
     * Un envío nacional necesita guía desde «Guía generada».
     */
    private function faltaGuia(ModoDeEnvio $modo, ?string $guia, FaseDeEnvio $fase): bool
    {
        return $modo === ModoDeEnvio::Nacional && $fase->exigeGuiaEnNacional() && blank($guia);
    }

    /**
     * El transportista debe estar activo en la lista global; el que el envío
     * ya tenía se conserva aunque Crokis lo haya apagado después.
     */
    private function transportistaElegido(string $clave, Envio $envio): Transportista
    {
        $transportista = Transportista::query()->where('clave', $clave)->first();

        if ($transportista === null || (! $transportista->activo && $transportista->getKey() !== $envio->transportista_id)) {
            throw ValidationException::withMessages(['transportista' => 'Elegí un transportista de la lista.']);
        }

        return $transportista;
    }

    /**
     * @param  array<string, mixed>  $entrada
     * @return array{modo: ModoDeEnvio, transportista: string, mensajero: ?string, guia: ?string, destino: string, llegada: ?CarbonImmutable, bultos: ?int, peso: ?string, costo: ?int, paga: string, fase: FaseDeEnvio}
     *
     * @throws ValidationException
     */
    private function validar(array $entrada, Pedido $pedido, bool $avisado): array
    {
        $texto = static fn (string $campo): ?string => ($valor = trim((string) ($entrada[$campo] ?? ''))) === '' ? null : $valor;

        $normalizada = [
            'modo' => $texto('modo'),
            'transportista' => $texto('transportista'),
            'mensajero' => $texto('mensajero'),
            'guia' => $texto('guia'),
            'destino' => $texto('destino'),
            'llegada' => $texto('llegada'),
            'bultos' => $texto('bultos'),
            // Se acepta la coma decimal.
            'peso' => ($peso = $texto('peso')) !== null ? str_replace(',', '.', $peso) : null,
            'costoCentavos' => $entrada['costoCentavos'] ?? 0,
            'paga' => $texto('paga'),
            'fase' => $texto('fase'),
        ];

        $validador = Validator::make($normalizada, [
            'modo' => ['required', Rule::enum(ModoDeEnvio::class)],
            'transportista' => ['required', 'string', 'max:40'],
            'mensajero' => ['nullable', 'string', 'max:120'],
            'guia' => ['nullable', 'string', 'max:60'],
            'destino' => ['required', 'string', 'max:255'],
            'llegada' => ['nullable', 'string', 'max:40'],
            'bultos' => ['nullable', 'integer', 'min:1', 'max:999'],
            'peso' => ['nullable', 'numeric', 'min:0.01', 'max:99999.99'],
            'costoCentavos' => ['required', 'integer', 'min:0', 'max:99999999999'],
            'paga' => ['required', Rule::in(array_keys(self::PAGAN))],
            'fase' => ['required', Rule::enum(FaseDeEnvio::class)],
        ], self::MENSAJES);

        $llegada = null;

        $validador->after(function ($validador) use ($normalizada, $pedido, $avisado, &$llegada): void {
            $errores = $validador->errors();

            if ($normalizada['llegada'] !== null && ! $errores->has('llegada')) {
                $llegada = $this->fechas->leer($normalizada['llegada'], $this->ahora($pedido->taller_id));

                if ($llegada === null) {
                    $errores->add('llegada', 'Escribí la fecha como 18 sep o 18/09/2026.');
                }
            }

            $modo = ModoDeEnvio::tryFrom((string) $normalizada['modo']);
            $fase = FaseDeEnvio::tryFrom((string) $normalizada['fase']);

            if ($modo === null || $fase === null || $errores->has('guia')) {
                return;
            }

            if ($this->faltaGuia($modo, $normalizada['guia'], $fase)) {
                $errores->add('guia', 'Poné el número de guía: un envío nacional lo necesita desde «Guía generada».');
            } elseif ($avisado && $modo === ModoDeEnvio::Nacional && $normalizada['guia'] === null) {
                $errores->add('guia', 'Poné la guía para poder enviarlo.');
            }
        });

        $validador->validate();

        return [
            'modo' => ModoDeEnvio::from($normalizada['modo']),
            'transportista' => $normalizada['transportista'],
            'mensajero' => $normalizada['mensajero'],
            'guia' => $normalizada['guia'],
            'destino' => $normalizada['destino'],
            'llegada' => $llegada,
            'bultos' => $normalizada['bultos'] !== null ? (int) $normalizada['bultos'] : null,
            'peso' => $normalizada['peso'] !== null ? number_format((float) $normalizada['peso'], 2, '.', '') : null,
            'costo' => (int) $normalizada['costoCentavos'] > 0 ? (int) $normalizada['costoCentavos'] : null,
            'paga' => $normalizada['paga'],
            'fase' => FaseDeEnvio::from($normalizada['fase']),
        ];
    }

    private function ahora(int $tallerId): CarbonImmutable
    {
        $zona = Taller::query()->whereKey($tallerId)->value('zona_horaria');

        return CarbonImmutable::now($zona ?? config('app.timezone'));
    }
}
