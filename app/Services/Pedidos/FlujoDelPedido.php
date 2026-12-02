<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoMockup;
use App\Enums\EstadoPedido;
use App\Enums\FaseDeEnvio;
use App\Models\Logistica\Envio;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Mockup;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\PedidoHistorial;
use App\Services\Auditoria\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La máquina de estados del pedido. Es el único camino para cambiar el
 * estado: lo usan el tablero, el detalle y cualquier otro módulo, y nada
 * se decide en el navegador.
 *
 * Un pedido avanza UN paso del flujo (recibido → aprobado → en producción →
 * listo → listo para entregar → entregado en taller). Entregado en taller
 * solo existe para los que retira el cliente: el cierre de los de domicilio
 * lo da Entregas. Un recibido se puede rechazar, y un pedido se puede
 * devolver UN paso para corregir un error. Un borrador, un rechazado o un
 * pedido ya entregado no se mueven.
 *
 * Permisos: `pedidos.cambiar_estado` mueve cualquier pedido. Además,
 * `pedidos.gestionar` cotiza y rechaza un recibido, y `produccion.avanzar_tareas`
 * marca «Listo» un pedido en producción que la persona tiene asignado.
 */
final class FlujoDelPedido
{
    /** Evento, etiqueta del historial y fila de bitácora de cada estado al que se avanza. */
    private const LINEAS = [
        'aprobado' => ['pedido.aprobado', 'Cotizado y aprobado'],
        'en_produccion' => ['pedido.en_produccion', 'En producción'],
        'listo' => ['pedido.listo', 'Pedido listo'],
        'listo_para_entregar' => ['pedido.listo_para_entregar', 'Listo para entregar'],
        'entregado_en_taller' => ['pedido.entregado', 'Entregado en taller'],
    ];

    public function __construct(private readonly Bitacora $bitacora) {}

    public function siguiente(EstadoPedido $estado): ?EstadoPedido
    {
        $flujo = EstadoPedido::flujo();
        $posicion = array_search($estado, $flujo, true);

        return $posicion === false ? null : ($flujo[$posicion + 1] ?? null);
    }

    public function anterior(EstadoPedido $estado): ?EstadoPedido
    {
        $flujo = EstadoPedido::flujo();
        $posicion = array_search($estado, $flujo, true);

        return $posicion === false || $posicion === 0 ? null : $flujo[$posicion - 1];
    }

    /**
     * A qué estados puede mover esta persona el pedido: lo que la pantalla
     * ofrece. No consulta la base; las reglas que sí (el mockup, que el
     * pedido sea suyo) las vuelve a aplicar {@see mover()}.
     *
     * @return list<EstadoPedido>
     */
    public function destinos(Pedido $pedido, Usuario $actor): array
    {
        $candidatos = array_filter([
            $this->siguiente($pedido->estado),
            $pedido->estado === EstadoPedido::Recibido ? EstadoPedido::Rechazado : null,
            $this->anterior($pedido->estado),
        ]);

        return array_values(array_filter(
            $candidatos,
            fn (EstadoPedido $destino): bool => $this->motivoDeRechazo($pedido, $destino, $actor) === null,
        ));
    }

    /**
     * @throws ValidationException
     */
    public function mover(Pedido $pedido, EstadoPedido $destino, Usuario $actor): Pedido
    {
        return DB::transaction(function () use ($pedido, $destino, $actor): Pedido {
            // Dos personas moviendo el mismo pedido a la vez: la segunda ve el estado ya cambiado.
            $actual = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['estado' => 'Ese pedido ya no existe.']);

            if (! Pedido::query()->visiblesPara($actor)->whereKey($actual->getKey())->exists()) {
                throw ValidationException::withMessages(['estado' => 'No tenés acceso a este pedido.']);
            }

            $motivo = $this->motivoDeRechazo($actual, $destino, $actor) ?? $this->motivoDeNegocio($actual, $destino);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['estado' => $motivo]);
            }

            $origen = $actual->estado;
            $actual->forceFill([
                'estado' => $destino,
                'entregado_at' => $destino === EstadoPedido::EntregadoEnTaller ? now() : null,
            ])->save();

            // Un Operario (sin permiso de cambiar estados) cierra el pedido terminando lo suyo.
            if ($destino === EstadoPedido::Listo && $origen === EstadoPedido::EnProduccion && ! $actor->can('pedidos.cambiar_estado')) {
                $this->terminarLasTareasDe($actual, $actor);
            }

            $this->dejarRegistro($actual, $origen, $destino, $actor);

            return $actual;
        });
    }

    /**
     * Cierra un pedido a domicilio cuando su envío llegó a la fase «Entregado»:
     * `listo_para_entregar → entregado_en_taller`, el único estado final. Lo
     * llama Entregas, que ya comprobó `entregas.gestionar`; por eso acá no se
     * pide `pedidos.cambiar_estado` ni que el pedido sea «de la persona».
     * Es idempotente: si el pedido ya está cerrado no hace nada.
     *
     * @throws ValidationException
     */
    public function cerrarPorEntrega(Pedido $pedido, Usuario $actor): void
    {
        DB::transaction(function () use ($pedido, $actor): void {
            $actual = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['estado' => 'Ese pedido ya no existe.']);

            if (! $actual->esADomicilio()) {
                throw ValidationException::withMessages(['estado' => 'Solo un pedido a domicilio se cierra por su entrega.']);
            }

            if ($actual->estaCerrado()) {
                return;
            }

            if ($actual->estado !== EstadoPedido::ListoParaEntregar) {
                throw ValidationException::withMessages(['estado' => "Un pedido en «{$actual->estado->etiqueta()}» todavía no se puede cerrar por entrega."]);
            }

            $envio = Envio::query()->where('pedido_id', $actual->getKey())->first();

            if ($envio === null || $envio->fase !== FaseDeEnvio::Entregado) {
                throw ValidationException::withMessages(['estado' => 'El envío todavía no llegó a la fase «Entregado».']);
            }

            $actual->forceFill(['estado' => EstadoPedido::EntregadoEnTaller, 'entregado_at' => $envio->entregado_at ?? now()])->save();

            PedidoHistorial::query()->create([
                'pedido_id' => $actual->getKey(),
                'evento' => 'pedido.entregado',
                'etiqueta' => 'Entregado al cliente',
                'estado_anterior' => EstadoPedido::ListoParaEntregar->value,
                'estado_nuevo' => EstadoPedido::EntregadoEnTaller->value,
                'usuario_id' => $actor->getKey(),
                'ocurrido_at' => now(),
            ]);

            $this->bitacora->registrar(
                'pedido', 'pedido.entregado', "Entregado al cliente: pedido {$actual->etiquetaNumero()}", null, $actual,
                ['de' => EstadoPedido::ListoParaEntregar->value, 'a' => EstadoPedido::EntregadoEnTaller->value], $actor, $actual->taller_id,
            );
        });
    }

    /**
     * Por qué NO se puede mover el pedido a ese estado, o nulo si se puede.
     * Solo mira el pedido y los permisos de la persona.
     */
    private function motivoDeRechazo(Pedido $pedido, EstadoPedido $destino, Usuario $actor): ?string
    {
        $origen = $pedido->estado;

        if ($origen === EstadoPedido::Borrador) {
            return 'Este pedido es un borrador: registralo antes de moverlo.';
        }

        if ($origen === EstadoPedido::Rechazado) {
            return 'Este pedido fue rechazado y ya no se puede mover.';
        }

        if ($pedido->estaCerrado()) {
            return 'Este pedido ya se entregó y no se puede mover.';
        }

        if ($destino === $origen) {
            return "El pedido ya está en «{$origen->etiqueta()}».";
        }

        $rechazo = $destino === EstadoPedido::Rechazado;

        if ($rechazo && $origen !== EstadoPedido::Recibido) {
            return 'Solo se puede rechazar un pedido recién recibido.';
        }

        if (! $rechazo && $destino !== $this->siguiente($origen) && $destino !== $this->anterior($origen)) {
            return "No se puede pasar de «{$origen->etiqueta()}» a «{$destino->etiqueta()}»: el pedido avanza un paso a la vez.";
        }

        if ($destino === EstadoPedido::EntregadoEnTaller && $pedido->esADomicilio()) {
            return 'Este pedido sale a domicilio: se cierra desde Entregas.';
        }

        return $this->tienePermiso($pedido, $destino, $actor)
            ? null
            : "No tenés permiso para pasar este pedido a «{$destino->etiqueta()}».";
    }

    private function tienePermiso(Pedido $pedido, EstadoPedido $destino, Usuario $actor): bool
    {
        if ($actor->can('pedidos.cambiar_estado')) {
            return true;
        }

        return match (true) {
            // Ventas cotiza y rechaza lo que recibe.
            $pedido->estado === EstadoPedido::Recibido && in_array($destino, [EstadoPedido::Aprobado, EstadoPedido::Rechazado], true) => $actor->can('pedidos.gestionar'),
            // El Operario termina su trabajo, pero no cierra el pedido mientras queden tareas de otros sin terminar.
            $pedido->estado === EstadoPedido::EnProduccion && $destino === EstadoPedido::Listo => $actor->can('produccion.avanzar_tareas') && ! $this->tieneTareasAjenasSinTerminar($pedido, $actor),
            default => false,
        };
    }

    /**
     * Quedan tareas del pedido sin terminar que no son de `$actor` (de otra persona o sin responsable).
     */
    private function tieneTareasAjenasSinTerminar(Pedido $pedido, Usuario $actor): bool
    {
        return Programacion::query()
            ->where('pedido_id', $pedido->getKey())
            ->where('estado', '!=', EstadoDeProgramacion::Terminada->value)
            ->where(fn ($consulta) => $consulta->whereNull('responsable_id')->orWhere('responsable_id', '!=', $actor->getKey()))
            ->exists();
    }

    /**
     * Quien cierra el pedido con «Marcar como listo» da por terminado su propio trabajo.
     */
    private function terminarLasTareasDe(Pedido $pedido, Usuario $actor): void
    {
        Programacion::query()
            ->where('pedido_id', $pedido->getKey())
            ->where('responsable_id', $actor->getKey())
            ->where('estado', '!=', EstadoDeProgramacion::Terminada->value)
            ->update(['estado' => EstadoDeProgramacion::Terminada->value]);
    }

    /**
     * Las reglas que necesitan consultar la base: no se manda a producción
     * lo que el cliente todavía no aprobó.
     */
    private function motivoDeNegocio(Pedido $pedido, EstadoPedido $destino): ?string
    {
        if ($pedido->estado !== EstadoPedido::Aprobado || $destino !== EstadoPedido::EnProduccion) {
            return null;
        }

        $mockup = Mockup::query()->where('pedido_id', $pedido->getKey())->orderByDesc('version')->first();

        if ($mockup === null) {
            // Un servicio que pide mockup no entra a producción sin uno aprobado; los demás sí.
            return $this->requiereMockup($pedido)
                ? 'Este pedido necesita un mockup aprobado por el cliente antes de entrar a producción. Subí el arte y registrá su aprobación (o quitá «Requiere mockup» del servicio en el catálogo).'
                : null;
        }

        return $mockup->estado !== EstadoMockup::Aprobado
            ? 'El cliente todavía no aprobó el mockup. Registrá su aprobación antes de mandar el pedido a producción.'
            : null;
    }

    private function requiereMockup(Pedido $pedido): bool
    {
        return DB::table('ventas.pedido_items as i')
            ->join('catalogo.servicios as s', 's.id', '=', 'i.servicio_id')
            ->where('i.pedido_id', $pedido->getKey())
            ->where('s.requiere_mockup', true)
            ->exists();
    }

    /**
     * Lo que impide que un pedido aprobado entre a producción, o nulo si puede entrar.
     * Lo usa Producción para no programar lo que no puede empezar.
     */
    public function motivoParaEntrarAProduccion(Pedido $pedido): ?string
    {
        return $pedido->estado === EstadoPedido::Aprobado
            ? $this->motivoDeNegocio($pedido, EstadoPedido::EnProduccion)
            : null;
    }

    /**
     * Programar un pedido aprobado en el calendario lo manda a producción: el calendario ya
     * comprobó el permiso de quien programa, por eso acá no se pide `pedidos.cambiar_estado`.
     * Respeta la regla del mockup y es idempotente (un pedido que ya está en producción no cambia).
     *
     * @throws ValidationException
     */
    public function entrarAProduccionAlProgramar(Pedido $pedido, Usuario $actor): void
    {
        DB::transaction(function () use ($pedido, $actor): void {
            $actual = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['estado' => 'Ese pedido ya no existe.']);

            if ($actual->estado !== EstadoPedido::Aprobado) {
                return;
            }

            $motivo = $this->motivoDeNegocio($actual, EstadoPedido::EnProduccion);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['estado' => "{$actual->etiquetaNumero()}: {$motivo}"]);
            }

            $actual->forceFill(['estado' => EstadoPedido::EnProduccion])->save();
            $pedido->setRawAttributes($actual->getAttributes(), true);

            PedidoHistorial::query()->create([
                'pedido_id' => $actual->getKey(),
                'evento' => 'pedido.en_produccion',
                'etiqueta' => 'Pasó a producción',
                'detalle' => 'Se programó en el calendario de producción',
                'estado_anterior' => EstadoPedido::Aprobado->value,
                'estado_nuevo' => EstadoPedido::EnProduccion->value,
                'usuario_id' => $actor->getKey(),
                'ocurrido_at' => now(),
            ]);
        });
    }

    private function dejarRegistro(Pedido $pedido, EstadoPedido $origen, EstadoPedido $destino, Usuario $actor): void
    {
        $retroceso = $destino !== EstadoPedido::Rechazado && $destino === $this->anterior($origen);

        [$evento, $etiqueta, $detalle] = match (true) {
            $destino === EstadoPedido::Rechazado => ['pedido.rechazado', 'Pedido rechazado', null],
            $retroceso => ['pedido.retroceso', "Regresó a «{$destino->etiqueta()}»", "Corrección: estaba en «{$origen->etiqueta()}»"],
            default => [...self::LINEAS[$destino->value], null],
        };

        PedidoHistorial::query()->create([
            'pedido_id' => $pedido->getKey(),
            'evento' => $evento,
            'etiqueta' => $etiqueta,
            'detalle' => $detalle,
            'estado_anterior' => $origen->value,
            'estado_nuevo' => $destino->value,
            'usuario_id' => $actor->getKey(),
            'ocurrido_at' => now(),
        ]);

        // Rechazar, devolver un paso y cerrar son decisiones que luego alguien va a preguntar.
        if ($retroceso || in_array($destino, [EstadoPedido::Rechazado, EstadoPedido::EntregadoEnTaller], true)) {
            $this->bitacora->registrar(
                'pedido', $evento,
                "{$etiqueta}: pedido {$pedido->etiquetaNumero()}",
                $detalle,
                $pedido,
                ['de' => $origen->value, 'a' => $destino->value],
                $actor,
                $pedido->taller_id,
            );
        }
    }
}
