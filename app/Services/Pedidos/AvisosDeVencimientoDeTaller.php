<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoDeProgramacion;
use App\Enums\TipoDeVencimiento;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use App\Notifications\Pedidos\AvisoDeVencimientoPorCorreo;
use App\Services\Comunicacion\Notificador;
use App\Services\Logistica\FechasDeEnvio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Los avisos de vencimiento de UN taller para un día: qué pedidos vencen o se
 * atrasaron, a quién le toca cada uno y qué se le deja (campana y correo).
 * Quien llama ya fijó el ámbito del taller (`ContextoTaller::comoTaller`), así
 * que las consultas de pedidos y producción solo ven lo suyo.
 *
 * Cada aviso queda anotado en `comunicacion.avisos_de_vencimiento`; esa fila,
 * y no la campana, es lo que impide repetirlo.
 */
final class AvisosDeVencimientoDeTaller
{
    private const PERMISO_VER = 'pedidos.ver';

    private const PERMISO_AVANZAR = 'produccion.avanzar_tareas';

    private const TABLA = 'comunicacion.avisos_de_vencimiento';

    public function __construct(
        private readonly Notificador $notificador,
        private readonly FechasDeEnvio $fechas,
    ) {}

    /**
     * @param  CarbonImmutable  $hoy  el día del taller, a las 00:00 en su zona horaria
     * @return array{por_vencer: int, atrasado: int} avisos dejados, por tipo
     */
    public function avisar(Taller $taller, CarbonImmutable $hoy): array
    {
        $pedidos = $this->pedidos($taller, $hoy);

        if ($pedidos === []) {
            return $this->conteoVacio();
        }

        $membresias = $this->membresias($taller);

        // Los avisos y sus registros se confirman juntos; los correos salen después,
        // para no sostener la transacción mientras el servidor de correo contesta.
        [$conteo, $correos] = DB::transaction(function () use ($taller, $pedidos, $membresias): array {
            $conteo = $this->conteoVacio();
            $correos = [];

            foreach ($this->repartir($pedidos, $membresias) as $usuarioId => $porTipo) {
                $usuario = $membresias[$usuarioId]->usuario;

                foreach ($porTipo as $suyos) {
                    foreach ($this->avisarA($taller, $usuario, $suyos) as $correo) {
                        $conteo[$correo['tipo']->value]++;

                        if ($correo['correo'] !== null) {
                            $correos[] = [$usuario, $correo['correo']];
                        }
                    }
                }
            }

            return [$conteo, $correos];
        });

        foreach ($correos as [$usuario, $correo]) {
            $this->enviar($usuario, $correo);
        }

        return $conteo;
    }

    /**
     * Los pedidos vivos que vencen en dos días o que están en un día de aviso de atraso.
     *
     * @return list<AvisosDeVencimientoPedido>
     */
    private function pedidos(Taller $taller, CarbonImmutable $hoy): array
    {
        $porVencer = $hoy->addDays(AvisosDeVencimiento::DIAS_DE_ANTICIPACION)->toDateString();
        $masAntiguo = $hoy->subDays(AvisosDeVencimiento::DIAS_MAXIMOS_DE_ATRASO)->toDateString();
        $ayer = $hoy->subDay()->toDateString();
        $filas = [];

        Pedido::query()
            ->pendientesDeEntrega()
            ->where(fn (Builder $fecha) => $fecha
                ->where('fecha_entrega', $porVencer)
                ->orWhereBetween('fecha_entrega', [$masAntiguo, $ayer]))
            ->with([
                'cliente',
                'programaciones' => fn ($trabajos) => $trabajos
                    ->whereNotNull('responsable_id')
                    ->where('estado', '!=', EstadoDeProgramacion::Terminada->value),
            ])
            ->chunkById(200, function (Collection $lote) use (&$filas, $taller, $hoy): void {
                foreach ($lote as $pedido) {
                    $filas[] = $this->fila($pedido, $taller, $hoy);
                }
            });

        return $filas;
    }

    private function fila(Pedido $pedido, Taller $taller, CarbonImmutable $hoy): AvisosDeVencimientoPedido
    {
        $entrega = $pedido->fecha_entrega->toDateString();
        $dias = (int) CarbonImmutable::parse($hoy->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($entrega, 'UTC'), false);
        $atraso = -$dias;

        return new AvisosDeVencimientoPedido(
            id: $pedido->getKey(),
            uuid: $pedido->uuid,
            etiqueta: $pedido->etiquetaNumero(),
            cliente: $pedido->cliente->nombre,
            entrega: $entrega,
            fecha: $this->fechas->enFormato($pedido->fecha_entrega, $taller->formato_fecha),
            tipo: $dias > 0 ? TipoDeVencimiento::PorVencer : TipoDeVencimiento::Atrasado,
            dias: $dias > 0 ? $dias : $atraso,
            // Un recordatorio cada 3 días de atraso: días 1-3 → 0, 4-6 → 1… (el primer aviso es el 0).
            recordatorio: $dias > 0 ? 0 : intdiv($atraso - 1, AvisosDeVencimiento::DIAS_ENTRE_AVISOS),
            responsables: $pedido->programaciones->pluck('responsable_id')->unique()->values()->all(),
        );
    }

    /**
     * Las personas activas del taller, por id de usuario.
     *
     * @return Collection<int, Membresia>
     */
    private function membresias(Taller $taller): Collection
    {
        return Membresia::query()
            ->where('taller_id', $taller->getKey())
            ->activas()
            ->with(['usuario', 'rol'])
            ->get()
            ->filter(static fn (Membresia $membresia): bool => ! $membresia->usuario->trashed() && $membresia->usuario->estaActivo())
            ->keyBy('usuario_id');
    }

    /**
     * Qué pedidos le tocan a cada persona, por tipo: todos a quien ve todos los
     * pedidos, y los suyos al responsable de un trabajo que puede avanzar sus tareas.
     * Una persona nunca recibe dos veces el mismo pedido.
     *
     * @param  list<AvisosDeVencimientoPedido>  $pedidos
     * @param  Collection<int, Membresia>  $membresias
     * @return array<int, array<string, list<AvisosDeVencimientoPedido>>>
     */
    private function repartir(array $pedidos, Collection $membresias): array
    {
        $veTodos = $membresias->filter(static fn (Membresia $m): bool => $m->rol->permite(self::PERMISO_VER))->keys()->all();
        $avanzan = $membresias->filter(static fn (Membresia $m): bool => $m->rol->permite(self::PERMISO_AVANZAR))->keys()->all();
        $reparto = [];

        foreach ($pedidos as $pedido) {
            $personas = array_unique([...$veTodos, ...array_intersect($pedido->responsables, $avanzan)]);

            foreach ($personas as $usuarioId) {
                $reparto[$usuarioId][$pedido->tipo->value][] = $pedido;
            }
        }

        return $reparto;
    }

    /**
     * Anota los avisos de la persona y deja los que no recibió antes: uno por
     * pedido o, si son más de tres del mismo tipo, un solo resumen.
     *
     * @param  non-empty-list<AvisosDeVencimientoPedido>  $pedidos  todos del mismo tipo
     * @return list<array{tipo: TipoDeVencimiento, correo: ?AvisoDeVencimientoPorCorreo}> un elemento por aviso con algún canal encendido
     */
    private function avisarA(Taller $taller, Usuario $usuario, array $pedidos): array
    {
        $nuevos = $this->anotar($taller, $usuario, $pedidos);

        if ($nuevos === []) {
            return [];
        }

        $tipo = $nuevos[0]->tipo;
        $porCorreo = $this->notificador->quierePorCorreo($usuario, $tipo->aviso());
        $grupos = count($nuevos) > AvisosDeVencimiento::UMBRAL_DE_RESUMEN
            ? [$nuevos]
            : array_map(static fn (AvisosDeVencimientoPedido $pedido): array => [$pedido], $nuevos);
        $entregas = [];

        foreach ($grupos as $grupo) {
            $enApp = $this->notificador->avisar(
                $usuario,
                tipo: $tipo->tipoDeNotificacion(),
                titulo: $this->titulo($tipo, $grupo),
                tono: $tipo->tono(),
                tallerId: $taller->getKey(),
                url: count($grupo) === 1
                    ? route('taller.pedidos.detalle', $grupo[0]->uuid, absolute: false)
                    : route('taller.pedidos', absolute: false),
                datos: $this->datos($tipo, $grupo),
                aviso: $tipo->aviso(),
            ) !== null;

            if ($enApp || $porCorreo) {
                $entregas[] = ['tipo' => $tipo, 'correo' => $porCorreo ? new AvisoDeVencimientoPorCorreo($tipo, $taller->getKey(), $grupo) : null];
            }
        }

        return $entregas;
    }

    /**
     * Deja constancia de los avisos y devuelve solo los que no estaban: la
     * restricción única de la tabla decide, así que dos corridas a la vez no
     * avisan dos veces.
     *
     * @param  non-empty-list<AvisosDeVencimientoPedido>  $pedidos
     * @return list<AvisosDeVencimientoPedido>
     */
    private function anotar(Taller $taller, Usuario $usuario, array $pedidos): array
    {
        $filas = array_map(static fn (AvisosDeVencimientoPedido $pedido): array => [
            'taller_id' => $taller->getKey(),
            'usuario_id' => $usuario->getKey(),
            'pedido_id' => $pedido->id,
            'tipo' => $pedido->tipo->value,
            'fecha_entrega' => $pedido->entrega,
            'recordatorio' => $pedido->recordatorio,
        ], $pedidos);

        $nuevos = DB::table(self::TABLA)
            ->insertOrIgnoreReturning($filas, ['pedido_id'], ['usuario_id', 'pedido_id', 'tipo', 'fecha_entrega', 'recordatorio'])
            ->pluck('pedido_id')
            ->all();

        return array_values(array_filter($pedidos, static fn (AvisosDeVencimientoPedido $pedido): bool => in_array($pedido->id, $nuevos, true)));
    }

    /**
     * @param  non-empty-list<AvisosDeVencimientoPedido>  $grupo
     */
    private function titulo(TipoDeVencimiento $tipo, array $grupo): string
    {
        if (count($grupo) > 1) {
            return $tipo->esAtrasado()
                ? 'Tenés '.count($grupo).' pedidos atrasados.'
                : 'Tenés '.count($grupo).' pedidos por vencer en '.AvisosDeVencimiento::DIAS_DE_ANTICIPACION.' días.';
        }

        $pedido = $grupo[0];
        $cliente = Str::limit($pedido->cliente, 80, '…');

        return $tipo->esAtrasado()
            ? "{$pedido->etiqueta} de {$cliente} venció el {$pedido->fecha} y sigue sin entregarse. Lleva {$pedido->dias} ".($pedido->dias === 1 ? 'día' : 'días').' de atraso.'
            : "{$pedido->etiqueta} de {$cliente} se entrega el {$pedido->fecha}. Faltan {$pedido->dias} días.";
    }

    /**
     * Lo que queda en `datos` de la campana. Un aviso de un pedido lo identifica
     * con `pedido` y `tipo`; un resumen trae el detalle de cada uno.
     *
     * @param  non-empty-list<AvisosDeVencimientoPedido>  $grupo
     * @return array<string, mixed>
     */
    private function datos(TipoDeVencimiento $tipo, array $grupo): array
    {
        $detalle = static fn (AvisosDeVencimientoPedido $pedido): array => [
            'pedido' => $pedido->uuid,
            'numero' => $pedido->etiqueta,
            'cliente' => $pedido->cliente,
            'fecha_entrega' => $pedido->entrega,
            ...($tipo->esAtrasado() ? ['dias_de_atraso' => $pedido->dias, 'recordatorio' => $pedido->recordatorio] : []),
        ];

        return count($grupo) === 1
            ? ['tipo' => $tipo->value, ...$detalle($grupo[0])]
            : ['tipo' => $tipo->value, 'resumen' => true, 'pedidos' => array_map($detalle, $grupo)];
    }

    /**
     * El aviso de la campana ya quedó: si el correo falla se reporta y el resto sigue.
     */
    private function enviar(Usuario $usuario, AvisoDeVencimientoPorCorreo $correo): void
    {
        try {
            $usuario->notify($correo);
        } catch (Throwable $excepcion) {
            report($excepcion);
        }
    }

    /**
     * @return array{por_vencer: int, atrasado: int}
     */
    private function conteoVacio(): array
    {
        return [TipoDeVencimiento::PorVencer->value => 0, TipoDeVencimiento::Atrasado->value => 0];
    }
}
