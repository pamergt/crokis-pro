<?php

namespace Tests\Feature\Pedidos;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\EstadoUsuario;
use App\Models\Comunicacion\Notificacion;
use App\Models\Comunicacion\PreferenciaNotificacion;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Programacion;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Notifications\Pedidos\AvisoDeVencimientoPorCorreo;
use App\Services\Pedidos\AvisosDeVencimiento;
use App\Services\Pedidos\AvisosDeVencimientoResumen;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * Los avisos del paso del tiempo: pedidos que vencen en dos días y pedidos
 * atrasados, con su recordatorio cada 3 días, sus destinatarios y su resumen.
 */
class AvisosDeVencimientoTest extends TestCase
{
    use PruebaDePedidos;

    /** El día de hoy en Guatemala, a las 00:00. */
    private CarbonImmutable $hoy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedidos();
        $this->hoy = $this->fijarHoy('2026-12-10 08:00:00');
        Notification::fake();
    }

    // --- Por vencer ----------------------------------------------------------------

    public function test_avisa_el_pedido_que_se_entrega_en_dos_dias_y_no_el_de_uno_ni_el_de_tres(): void
    {
        $dosDias = $this->pedidoEn(2);
        $this->pedidoEn(0);
        $this->pedidoEn(1);
        $this->pedidoEn(3);

        $resumen = $this->avisar();

        $this->assertSame(3, $resumen->porVencer);
        $this->assertSame(0, $resumen->atrasados);

        $aviso = $this->avisosDe($this->dueno, 'pedido.por_vencer')->sole();
        $this->assertSame('PD-1001 de Colegio Belén se entrega el 12/12/2026. Faltan 2 días.', $aviso->titulo);
        $this->assertSame('aviso', $aviso->tono->value);
        $this->assertSame($this->taller->getKey(), $aviso->taller_id);
        $this->assertSame("/pedidos/{$dosDias->uuid}", $aviso->url);
        // jsonb no conserva el orden de las claves.
        $this->assertEquals(['tipo' => 'por_vencer', 'pedido' => $dosDias->uuid, 'numero' => 'PD-1001', 'cliente' => 'Colegio Belén', 'fecha_entrega' => '2026-12-12'], $aviso->datos);
    }

    public function test_la_fecha_del_aviso_sigue_el_formato_de_fecha_del_taller(): void
    {
        $this->taller->forceFill(['formato_fecha' => 'AAAA-MM-DD'])->save();
        $this->pedidoEn(2);

        $this->avisar();

        $this->assertStringContainsString('se entrega el 2026-12-12.', $this->avisosDe($this->dueno, 'pedido.por_vencer')->sole()->titulo);
    }

    public function test_solo_cuentan_los_pedidos_vivos(): void
    {
        foreach ([EstadoPedido::Recibido, EstadoPedido::Aprobado, EstadoPedido::EnProduccion, EstadoPedido::Listo, EstadoPedido::ListoParaEntregar] as $estado) {
            $this->pedidoEn(2, ['estado' => $estado]);
        }

        foreach ([EstadoPedido::Borrador, EstadoPedido::Rechazado, EstadoPedido::EntregadoEnTaller] as $estado) {
            $this->pedidoEn(2, ['estado' => $estado]);
            $this->pedidoEn(-3, ['estado' => $estado]);
        }

        $entregado = $this->pedidoEn(2);
        $entregado->forceFill(['entregado_at' => now()])->save();
        $borrado = $this->pedidoEn(2);
        $borrado->delete();

        $resumen = $this->avisar();

        $this->assertSame(3, $resumen->porVencer, 'cinco pedidos vivos son un resumen para cada una de las tres personas');
        $this->assertSame(0, $resumen->atrasados);
        $this->assertCount(5, $this->avisosDe($this->dueno, 'pedido.por_vencer')->sole()->datos['pedidos']);
    }

    // --- Atrasados -----------------------------------------------------------------

    public function test_avisa_el_atraso_la_primera_manana_y_recuerda_cada_tres_dias_hasta_cuatro_veces(): void
    {
        $pedido = $this->pedidoEn(0);
        $entrega = $this->hoy;
        $esperado = [];

        // Pasa la fecha de entrega: el aviso es el día 1, los recordatorios los días 4, 7, 10 y 13.
        foreach (range(0, 20) as $atraso) {
            $this->fijarHoy($entrega->addDays($atraso)->setTime(8, 0)->toDateTimeString());
            $this->avisar();

            if (in_array($atraso, [1, 4, 7, 10, 13], true)) {
                $esperado[] = $atraso;
            }

            $this->assertSame($esperado, $this->avisosDe($this->dueno, 'pedido.atrasado')->map(fn (Notificacion $n): int => $n->datos['dias_de_atraso'])->sort()->values()->all(), "día {$atraso} de atraso");
        }

        $this->assertCount(5, $esperado, 'el aviso más cuatro recordatorios, y nada después');
        $primero = $this->avisosDe($this->dueno, 'pedido.atrasado')->sortBy('id')->first();
        $this->assertSame("{$pedido->etiquetaNumero()} de Colegio Belén venció el 10/12/2026 y sigue sin entregarse. Lleva 1 día de atraso.", $primero->titulo);
        $this->assertSame('alerta', $primero->tono->value);
        $this->assertSame(0, $primero->datos['recordatorio']);
        $this->assertSame(4, $this->avisosDe($this->dueno, 'pedido.atrasado')->max(fn (Notificacion $n): int => $n->datos['recordatorio']));
    }

    public function test_si_un_dia_no_corrio_el_aviso_sale_en_la_siguiente_corrida_de_su_ventana(): void
    {
        $this->pedidoEn(-5);

        $this->avisar();

        $aviso = $this->avisosDe($this->dueno, 'pedido.atrasado')->sole();
        $this->assertStringContainsString('Lleva 5 días de atraso.', $aviso->titulo);
        $this->assertSame(1, $aviso->datos['recordatorio']);
    }

    public function test_un_pedido_reprogramado_que_vuelve_a_atrasarse_se_avisa_otra_vez(): void
    {
        $pedido = $this->pedidoEn(-1);
        $this->avisar();
        $this->assertCount(1, $this->avisosDe($this->dueno, 'pedido.atrasado'));

        // Se reprograma al 14: avisa que vence el 12 y vuelve a avisar el atraso el 15.
        $pedido->forceFill(['fecha_entrega' => '2026-12-14'])->save();
        $this->fijarHoy('2026-12-12 08:00:00');
        $this->avisar();
        $this->fijarHoy('2026-12-15 08:00:00');
        $this->avisar();

        $this->assertCount(3, $this->avisosDe($this->dueno, 'pedido.atrasado')->merge($this->avisosDe($this->dueno, 'pedido.por_vencer')), 'el atraso original, el aviso de vencer y el atraso nuevo');
    }

    // --- Destinatarios -------------------------------------------------------------

    public function test_le_llega_a_quien_ve_todos_los_pedidos_y_no_a_quien_no_esta_asignado(): void
    {
        $this->pedidoEn(2);

        $this->avisar();

        foreach ([$this->dueno, $this->gerente, $this->ventas] as $persona) {
            $this->assertCount(1, $this->avisosDe($persona, 'pedido.por_vencer'));
        }
        $this->assertCount(0, $this->avisosDe($this->operario, 'pedido.por_vencer'));
    }

    public function test_los_destinatarios_son_los_que_el_mecanismo_de_permisos_deja_ver_pedidos(): void
    {
        $this->pedidoEn(2);
        $this->avisar();

        $conPermiso = $this->taller->membresias()->with(['usuario', 'rol'])->get()
            ->filter(fn ($membresia): bool => $this->contexto()->comoTaller($this->taller, fn (): bool => $membresia->usuario->can('pedidos.ver'), $membresia))
            ->pluck('usuario_id')->sort()->values()->all();
        $avisados = Notificacion::query()->where('tipo', 'pedido.por_vencer')->pluck('usuario_id')->sort()->values()->all();

        $this->assertNotEmpty($conPermiso);
        $this->assertSame($conPermiso, $avisados);
    }

    public function test_el_operario_responsable_recibe_el_aviso_de_su_pedido_sin_duplicarse(): void
    {
        $suyo = $this->pedidoEn(2, ['asignado' => $this->operario]);
        $this->pedidoEn(2);
        // Dos trabajos del mismo pedido a nombre del mismo operario no repiten el aviso.
        $this->trabajo($suyo, $this->operario);

        $this->avisar();

        $avisos = $this->avisosDe($this->operario, 'pedido.por_vencer');
        $this->assertCount(1, $avisos);
        $this->assertSame($suyo->uuid, $avisos->sole()->datos['pedido']);
        $this->assertCount(2, $this->avisosDe($this->dueno, 'pedido.por_vencer'), 'quien ve todos recibe los dos pedidos');
    }

    public function test_quien_ve_todo_y_ademas_es_responsable_recibe_un_solo_aviso_por_pedido(): void
    {
        $this->pedidoEn(2, ['asignado' => $this->gerente]);

        $this->avisar();

        $this->assertCount(1, $this->avisosDe($this->gerente, 'pedido.por_vencer'));
    }

    public function test_el_operario_no_recibe_el_aviso_si_ya_termino_su_trabajo(): void
    {
        $pedido = $this->pedidoEn(2, ['asignado' => $this->operario]);
        Programacion::query()->where('pedido_id', $pedido->getKey())->update(['estado' => 'terminada']);

        $this->avisar();

        $this->assertCount(0, $this->avisosDe($this->operario, 'pedido.por_vencer'));
    }

    public function test_el_operario_tambien_recibe_los_atrasos_de_sus_pedidos(): void
    {
        $this->pedidoEn(-2, ['asignado' => $this->operario]);

        $this->avisar();

        $this->assertCount(1, $this->avisosDe($this->operario, 'pedido.atrasado'));
    }

    public function test_no_avisa_a_personas_desactivadas_ni_con_la_invitacion_pendiente(): void
    {
        $desactivada = $this->crearMiembro($this->taller, ClaveRol::Ventas, EstadoMembresia::Desactivado);
        $pendiente = $this->crearMiembro($this->taller, ClaveRol::Ventas, EstadoMembresia::Pendiente);
        $suspendida = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        $suspendida->forceFill(['estado' => EstadoUsuario::Desactivado])->save();
        $eliminada = $this->crearMiembro($this->taller, ClaveRol::Gerente);
        $eliminada->delete();
        $this->pedidoEn(2);

        $this->avisar();

        foreach ([$desactivada, $pendiente, $suspendida, $eliminada] as $persona) {
            $this->assertSame(0, Notificacion::query()->where('usuario_id', $persona->getKey())->count());
        }
    }

    // --- Resumen -------------------------------------------------------------------

    public function test_con_tres_pedidos_del_mismo_tipo_hay_un_aviso_por_pedido(): void
    {
        foreach (range(1, 3) as $_) {
            $this->pedidoEn(2);
        }

        $resumen = $this->avisar();

        $this->assertCount(3, $this->avisosDe($this->dueno, 'pedido.por_vencer'));
        $this->assertSame(9, $resumen->porVencer, 'tres avisos para cada una de las tres personas');
    }

    public function test_con_mas_de_tres_pedidos_del_mismo_tipo_hay_un_solo_resumen_con_el_detalle(): void
    {
        $pedidos = collect(range(1, 5))->map(fn () => $this->pedidoEn(2, ['cliente' => $this->cliente]));

        $this->avisar();

        $aviso = $this->avisosDe($this->dueno, 'pedido.por_vencer')->sole();
        $this->assertSame('Tenés 5 pedidos por vencer en 2 días.', $aviso->titulo);
        $this->assertSame('/pedidos', $aviso->url);
        $this->assertTrue($aviso->datos['resumen']);
        $this->assertSame($pedidos->pluck('uuid')->all(), array_column($aviso->datos['pedidos'], 'pedido'));
        $this->assertEqualsCanonicalizing(['pedido', 'numero', 'cliente', 'fecha_entrega'], array_keys($aviso->datos['pedidos'][0]));
    }

    public function test_el_resumen_cuenta_cada_tipo_por_separado(): void
    {
        foreach (range(1, 4) as $_) {
            $this->pedidoEn(-1);
        }
        $this->pedidoEn(2);
        $this->pedidoEn(2);

        $this->avisar();

        $this->assertSame('Tenés 4 pedidos atrasados.', $this->avisosDe($this->dueno, 'pedido.atrasado')->sole()->titulo);
        $this->assertCount(2, $this->avisosDe($this->dueno, 'pedido.por_vencer'), 'dos por vencer no llegan al resumen');
    }

    public function test_el_resumen_de_un_operario_cuenta_solo_sus_pedidos(): void
    {
        foreach (range(1, 4) as $_) {
            $this->pedidoEn(2, ['asignado' => $this->operario]);
        }
        $this->pedidoEn(2);

        $this->avisar();

        $this->assertSame('Tenés 4 pedidos por vencer en 2 días.', $this->avisosDe($this->operario, 'pedido.por_vencer')->sole()->titulo);
        $this->assertSame('Tenés 5 pedidos por vencer en 2 días.', $this->avisosDe($this->dueno, 'pedido.por_vencer')->sole()->titulo);
    }

    public function test_si_llegan_pedidos_nuevos_despues_de_un_resumen_solo_se_avisan_esos(): void
    {
        foreach (range(1, 4) as $_) {
            $this->pedidoEn(2);
        }
        $this->avisar();

        $nuevo = $this->pedidoEn(2);
        $this->avisar();

        $avisos = $this->avisosDe($this->dueno, 'pedido.por_vencer');
        $this->assertCount(2, $avisos);
        $this->assertSame($nuevo->uuid, $avisos->sortByDesc('id')->first()->datos['pedido']);
    }

    // --- Aislamiento, talleres y zona horaria -------------------------------------------

    public function test_cada_aviso_lleva_su_taller_y_nunca_un_pedido_de_otro(): void
    {
        $otro = $this->crearTaller()->refresh();
        [$clienteOtro] = $this->clienteYServicio($otro, 'Cliente Ajeno');
        $compartida = $this->crearMiembro($this->taller, ClaveRol::Ventas);
        $this->crearMiembro($otro, ClaveRol::Ventas, usuario: $compartida);

        $propio = $this->pedidoEn(2);
        $ajeno = $this->pedidoEn(2, ['taller' => $otro, 'cliente' => $clienteOtro]);

        $this->avisar();

        $deEste = Notificacion::query()->where('taller_id', $this->taller->getKey())->get();
        $deOtro = Notificacion::query()->where('taller_id', $otro->getKey())->get();

        $this->assertSame([$propio->uuid], $deEste->pluck('datos.pedido')->unique()->values()->all());
        $this->assertSame([$ajeno->uuid], $deOtro->pluck('datos.pedido')->unique()->values()->all());
        $this->assertFalse($deEste->contains(fn (Notificacion $n): bool => str_contains($n->titulo, 'Cliente Ajeno')));
        $this->assertCount(0, $deEste->whereIn('usuario_id', [$this->duenoDe($otro)->getKey()]));
        $this->assertCount(1, $deEste->where('usuario_id', $compartida->getKey()));
        $this->assertCount(1, $deOtro->where('usuario_id', $compartida->getKey()));
        $this->assertSame(0, Notificacion::query()->whereNull('taller_id')->count());
    }

    public function test_los_talleres_suspendidos_pendientes_o_eliminados_no_reciben_avisos(): void
    {
        $estados = [
            'suspendido' => $this->crearTaller(['estado' => 'suspendido', 'suspendido_at' => now()]),
            'pendiente' => $this->crearTaller(['estado' => 'pendiente']),
            'eliminado' => $this->crearTaller(),
        ];
        $estados['eliminado']->delete();

        foreach ($estados as $taller) {
            [$cliente] = $this->clienteYServicio($taller->refresh(), 'Cliente de '.$taller->getKey());
            $this->pedidoEn(2, ['taller' => $taller, 'cliente' => $cliente]);
        }
        $this->pedidoEn(2);

        $resumen = $this->avisar();

        $this->assertSame(1, $resumen->talleres);
        $this->assertSame([$this->taller->getKey()], Notificacion::query()->distinct()->pluck('taller_id')->all());
    }

    public function test_hoy_es_el_dia_de_la_zona_horaria_de_cada_taller(): void
    {
        $tokio = $this->crearTaller(['zona_horaria' => 'Asia/Tokyo'])->refresh();
        [$clienteTokio] = $this->clienteYServicio($tokio, 'Cliente de Tokio');
        $this->pedidoEn(0, ['fecha_entrega' => '2026-12-12']);
        $this->pedidoEn(0, ['fecha_entrega' => '2026-12-13']);
        $this->pedidoEn(0, ['taller' => $tokio, 'cliente' => $clienteTokio, 'fecha_entrega' => '2026-12-12']);
        $this->pedidoEn(0, ['taller' => $tokio, 'cliente' => $clienteTokio, 'fecha_entrega' => '2026-12-13']);

        // 23:30 del 10 en Guatemala (UTC-6) es ya el 11 a las 14:30 en Tokio (UTC+9).
        $this->fijarHoy('2026-12-10 23:30:00');
        $this->avisar();

        $guatemala = Notificacion::query()->where('taller_id', $this->taller->getKey())->where('usuario_id', $this->dueno->getKey())->sole();
        $japon = Notificacion::query()->where('taller_id', $tokio->getKey())->where('usuario_id', $this->duenoDe($tokio)->getKey())->sole();

        $this->assertSame('2026-12-12', $guatemala->datos['fecha_entrega']);
        $this->assertSame('2026-12-13', $japon->datos['fecha_entrega']);
    }

    public function test_el_borde_de_medianoche_cambia_el_dia_del_taller(): void
    {
        $this->pedidoEn(0, ['fecha_entrega' => '2026-12-12']);

        // 23:59 del 9 en Guatemala: hoy es el 9, el pedido del 12 vence en tres días.
        $this->fijarHoy('2026-12-09 23:59:00');
        $this->avisar();
        $this->assertSame(0, Notificacion::query()->count());

        // Un minuto después ya es el 10.
        $this->fijarHoy('2026-12-10 00:00:00');
        $this->avisar();
        $this->assertSame(3, Notificacion::query()->count());
    }

    // --- Idempotencia y preferencias -----------------------------------------------------

    public function test_correrlo_dos_veces_el_mismo_dia_no_duplica_nada(): void
    {
        $this->pedidoEn(2);
        $this->pedidoEn(-1);

        $primera = $this->avisar();
        $notificaciones = Notificacion::query()->count();
        $registros = DB::table('comunicacion.avisos_de_vencimiento')->count();
        $segunda = $this->avisar();

        $this->assertSame(6, $primera->porVencer + $primera->atrasados);
        $this->assertSame(0, $segunda->porVencer + $segunda->atrasados);
        $this->assertSame($notificaciones, Notificacion::query()->count());
        $this->assertSame($registros, DB::table('comunicacion.avisos_de_vencimiento')->count());
        Notification::assertCount(6);
    }

    public function test_con_la_campana_apagada_solo_sale_el_correo_y_no_se_repite(): void
    {
        $this->preferencia($this->dueno, 'pedido_proximo_a_vencer', enApp: false, porCorreo: true);
        $this->pedidoEn(2);

        $this->avisar();
        $this->avisar();

        $this->assertCount(0, $this->avisosDe($this->dueno, 'pedido.por_vencer'));
        Notification::assertSentToTimes($this->dueno, AvisoDeVencimientoPorCorreo::class, 1);
    }

    public function test_con_el_correo_apagado_solo_queda_la_campana(): void
    {
        $this->preferencia($this->dueno, 'pedido_proximo_a_vencer', enApp: true, porCorreo: false);
        $this->pedidoEn(2);

        $this->avisar();

        $this->assertCount(1, $this->avisosDe($this->dueno, 'pedido.por_vencer'));
        Notification::assertNotSentTo($this->dueno, AvisoDeVencimientoPorCorreo::class);
        Notification::assertSentTo($this->gerente, AvisoDeVencimientoPorCorreo::class);
    }

    public function test_con_los_dos_canales_apagados_no_se_avisa_ni_se_cuenta_y_encenderlos_despues_no_trae_lo_viejo(): void
    {
        $this->preferencia($this->dueno, 'pedido_proximo_a_vencer', enApp: false, porCorreo: false);
        $this->pedidoEn(-1);

        $resumen = $this->avisar();
        $this->assertSame(2, $resumen->atrasados, 'solo las otras dos personas');

        $this->preferencia($this->dueno, 'pedido_proximo_a_vencer', enApp: true, porCorreo: true);
        $this->avisar();

        $this->assertCount(0, $this->avisosDe($this->dueno, 'pedido.atrasado'));
        Notification::assertNotSentTo($this->dueno, AvisoDeVencimientoPorCorreo::class);
    }

    public function test_los_valores_por_defecto_son_campana_y_correo_para_los_dos_avisos(): void
    {
        $this->pedidoEn(2);
        $this->pedidoEn(-1);

        $this->avisar();

        Notification::assertSentToTimes($this->dueno, AvisoDeVencimientoPorCorreo::class, 2);
        $this->assertCount(2, Notificacion::query()->where('usuario_id', $this->dueno->getKey())->get());
    }

    // --- Correo --------------------------------------------------------------------------

    public function test_el_correo_de_un_pedido_por_vencer_usa_la_plantilla_entrega(): void
    {
        $this->sembrarPlantilla('entrega', 'En dos días entregás {pedido}', 'Hola {nombre}, el pedido {pedido} de {cliente} se entrega el {fecha}. Revisá que esté listo.');
        $this->pedidoEn(2);
        $this->avisar();

        Notification::assertSentTo($this->ventas, AvisoDeVencimientoPorCorreo::class, function (AvisoDeVencimientoPorCorreo $correo) {
            $mensaje = $correo->toMail($this->ventas);

            $this->assertSame('En dos días entregás PD-1001', $mensaje->subject);
            $this->assertSame("Hola {$this->ventas->primerNombre()},", $mensaje->greeting);
            $this->assertSame(['El pedido PD-1001 de Colegio Belén se entrega el 12/12/2026. Revisá que esté listo.'], $mensaje->introLines);
            $this->assertStringContainsString('/pedidos/', $mensaje->actionUrl);
            $this->assertSame('entrega', $correo->claveDeCorreo());
            $this->assertSame($this->taller->getKey(), $correo->tallerDeCorreo());

            return true;
        });
    }

    public function test_el_correo_sin_plantilla_activa_y_el_de_atraso_llevan_un_texto_fijo(): void
    {
        $this->pedidoEn(2);
        $this->pedidoEn(-2);
        $this->avisar();

        $enviados = Notification::sent($this->ventas, AvisoDeVencimientoPorCorreo::class);
        $this->assertCount(2, $enviados);

        $mensajes = $enviados->mapWithKeys(fn (AvisoDeVencimientoPorCorreo $correo): array => [$correo->claveDeCorreo() => $correo->toMail($this->ventas)]);
        $this->assertSame('En dos días entregás PD-1001', $mensajes['entrega']->subject);
        $this->assertSame('Atraso: PD-1002 de Colegio Belén', $mensajes['pedido_atrasado']->subject);
        $this->assertStringContainsString('Lleva 2 días de atraso.', $mensajes['pedido_atrasado']->introLines[0]);
    }

    public function test_el_correo_de_un_resumen_lista_los_pedidos_y_neutraliza_el_nombre_del_cliente(): void
    {
        $malicioso = Cliente::query()->create(['taller_id' => $this->taller->getKey(), 'nombre' => 'Cliente [pinchá acá](https://x.test)', 'telefono' => '5548 2210', 'forma_pago' => 'anticipo_50']);
        foreach (range(1, 4) as $_) {
            $this->pedidoEn(2, ['cliente' => $malicioso]);
        }
        $this->avisar();

        Notification::assertSentTo($this->ventas, AvisoDeVencimientoPorCorreo::class, function (AvisoDeVencimientoPorCorreo $correo) {
            $mensaje = $correo->toMail($this->ventas);

            $this->assertSame('Tenés 4 pedidos por vencer', $mensaje->subject);
            $this->assertCount(5, $mensaje->introLines);
            $this->assertStringContainsString('\[pinchá acá\]\(https://x.test\)', $mensaje->introLines[1]);

            return true;
        });
    }

    public function test_un_correo_que_falla_se_reporta_y_el_aviso_de_la_campana_queda(): void
    {
        Exceptions::fake();
        // Acá los correos salen de verdad (no son el doble de prueba del resto) y el servidor falla.
        $this->app->forgetInstance(ChannelManager::class);
        Notification::clearResolvedInstance(ChannelManager::class);
        Event::listen(NotificationSending::class, static fn () => throw new RuntimeException('Servidor de correo caído'));
        $this->pedidoEn(2);

        $resumen = $this->avisar();

        $this->assertSame(0, $resumen->fallidos);
        $this->assertSame(3, $resumen->porVencer);
        $this->assertCount(1, $this->avisosDe($this->dueno, 'pedido.por_vencer'));
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Servidor de correo caído');
    }

    // --- Robustez --------------------------------------------------------------------------

    public function test_un_taller_que_falla_se_reporta_y_no_frena_a_los_demas(): void
    {
        Exceptions::fake();
        // Un taller con una zona horaria que no existe no se puede revisar.
        $roto = $this->crearTaller(['zona_horaria' => 'Marte/Olimpo'])->refresh();
        [$clienteRoto] = $this->clienteYServicio($roto, 'Cliente roto');
        $this->pedidoEn(2, ['taller' => $roto, 'cliente' => $clienteRoto]);
        $bueno = $this->crearTaller()->refresh();
        [$clienteBueno] = $this->clienteYServicio($bueno, 'Cliente bueno');
        $this->pedidoEn(2);
        $this->pedidoEn(2, ['taller' => $bueno, 'cliente' => $clienteBueno]);

        $resumen = $this->avisar();

        $this->assertSame(3, $resumen->talleres);
        $this->assertSame(1, $resumen->fallidos);
        $this->assertSame(2, Notificacion::query()->distinct()->count('taller_id'));
        $this->assertSame(0, Notificacion::query()->where('taller_id', $roto->getKey())->count());
        Exceptions::assertReportedCount(1);
    }

    public function test_el_ambito_vuelve_a_ser_el_de_antes_despues_de_avisar(): void
    {
        $this->pedidoEn(2);
        $this->contexto()->usarPlataforma();

        $this->avisar();

        $this->assertTrue($this->contexto()->esPlataforma());
        $this->assertNull($this->contexto()->taller());
    }

    public function test_la_plantilla_entrega_sembrada_con_el_asunto_viejo_se_corrige_y_la_editada_no_se_toca(): void
    {
        $migracion = require database_path('migrations/2026_12_03_110000_alinear_asunto_de_la_plantilla_entrega.php');
        $this->sembrarPlantilla('entrega', 'Mañana entregás {pedido}', 'Hola {nombre}.');

        $migracion->up();
        $this->assertSame('En dos días entregás {pedido}', DB::table('comunicacion.plantillas_correo')->where('clave', 'entrega')->value('asunto'));

        DB::table('comunicacion.plantillas_correo')->where('clave', 'entrega')->update(['asunto' => 'Se viene la entrega de {pedido}']);
        $migracion->up();
        $this->assertSame('Se viene la entrega de {pedido}', DB::table('comunicacion.plantillas_correo')->where('clave', 'entrega')->value('asunto'));
    }

    // --- Ayudas -------------------------------------------------------------------------

    private function avisar(): AvisosDeVencimientoResumen
    {
        return app(AvisosDeVencimiento::class)->avisar();
    }

    /**
     * Fija «ahora» a una hora de Guatemala y devuelve ese día a las 00:00.
     */
    private function fijarHoy(string $horaLocal): CarbonImmutable
    {
        $ahora = CarbonImmutable::parse($horaLocal, 'America/Guatemala');
        $this->travelTo($ahora);

        return $ahora->startOfDay();
    }

    /**
     * Un pedido que se entrega dentro de `$dias` días (negativo: ya pasó).
     *
     * @param  array<string, mixed>  $atributos
     */
    private function pedidoEn(int $dias, array $atributos = []): Pedido
    {
        return $this->pedido(['fecha_entrega' => $this->hoy->addDays($dias)->toDateString(), ...$atributos]);
    }

    private function trabajo(Pedido $pedido, Usuario $responsable): void
    {
        (new Programacion(['taller_id' => $pedido->taller_id, 'pedido_id' => $pedido->getKey(), 'responsable_id' => $responsable->getKey(), 'fecha' => $this->hoy->toDateString(), 'horas' => 2, 'estacion' => 1]))->save();
    }

    /**
     * @return Collection<int, Notificacion>
     */
    private function avisosDe(Usuario $usuario, string $tipo): Collection
    {
        return Notificacion::query()->where('usuario_id', $usuario->getKey())->where('tipo', $tipo)->orderBy('id')->get();
    }

    private function preferencia(Usuario $usuario, string $aviso, bool $enApp, bool $porCorreo): void
    {
        PreferenciaNotificacion::query()->updateOrCreate(
            ['usuario_id' => $usuario->getKey(), 'aviso' => $aviso],
            ['en_app' => $enApp, 'por_correo' => $porCorreo],
        );
    }

    private function sembrarPlantilla(string $clave, string $asunto, string $cuerpo): void
    {
        DB::table('comunicacion.plantillas_correo')->insert([
            'clave' => $clave, 'nombre' => 'Pedido próximo a entregar', 'asunto' => $asunto, 'cuerpo' => $cuerpo,
            'variables' => json_encode(['{nombre}', '{pedido}', '{cliente}', '{fecha}']), 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
