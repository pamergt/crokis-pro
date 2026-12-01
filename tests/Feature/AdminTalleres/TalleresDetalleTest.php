<?php

namespace Tests\Feature\AdminTalleres;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Plataforma\Taller;
use App\Models\Ventas\Cliente;
use App\Services\Plataforma\Talleres\EventoDeActividad;

/**
 * La ficha de un taller: datos, equipo, plan, uso y actividad reciente,
 * siempre de ese taller y de ningún otro.
 */
class TalleresDetalleTest extends PruebaDeTalleres
{
    public function test_muestra_los_datos_del_taller_y_de_su_dueno(): void
    {
        $taller = $this->tallerDe('Mono Branding', [
            'departamento' => 'Guatemala', 'municipio_zona' => 'Zona 9', 'nit' => '2841902-6',
            'created_at' => '2023-03-12 10:00:00', 'ultima_actividad_at' => now()->subMinutes(12),
        ], 'pro', 'mensual');
        $dueno = $this->duenoDe($taller);

        $this->detalle($this->crearInterno(), $taller)
            ->assertSee('Mono Branding')
            ->assertSee('Activo')
            ->assertSee('Guatemala · Zona 9 · alta el 12 mar 2023 · 1 usuario')
            ->assertSeeInOrder(['Nombre', 'Mono Branding', 'Ubicación', 'Guatemala · Zona 9', 'NIT', '2841902-6', 'Administrador', $dueno->nombre, 'Correo del admin', $dueno->correo, 'Fecha de alta', '12 mar 2023', 'Última actividad', 'Hace 12 minutos']);
    }

    public function test_un_taller_sin_nit_ni_ubicacion_dice_sin_definir(): void
    {
        $taller = $this->tallerDe('Mono Branding', ['departamento' => null, 'municipio_zona' => null, 'nit' => null]);

        $this->detalle($this->crearInterno(), $taller)->assertSeeInOrder(['NIT', 'Sin definir'])->assertSeeInOrder(['Ubicación', 'Sin definir']);
    }

    public function test_lista_al_equipo_con_su_rol_y_su_estado(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $gerente = $this->crearMiembro($taller, ClaveRol::Gerente);
        $elder = $this->crearMiembro($taller, ClaveRol::Operario, EstadoMembresia::Pendiente);
        $sandra = $this->crearMiembro($taller, ClaveRol::Ventas, EstadoMembresia::Desactivado);

        $this->detalle($this->crearInterno(), $taller)
            ->assertSee('4 usuarios')
            ->assertSeeInOrder([$this->duenoDe($taller)->nombre, 'Dueño / Admin', 'Activo', $gerente->nombre, 'Gerente / Producción', 'Activo', $elder->nombre, 'Operario', 'Pendiente', $sandra->nombre, 'Ventas / Recepción', 'Desactivado']);
    }

    public function test_el_equipo_de_otro_taller_no_aparece(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $otro = $this->tallerDe('Bordados Xela');
        $ajeno = $this->crearMiembro($otro, ClaveRol::Gerente);

        $this->detalle($this->crearInterno(), $taller)->assertDontSee($ajeno->nombre)->assertDontSee($ajeno->correo)->assertSee('1 usuario');
    }

    public function test_un_plan_de_pago_muestra_su_precio_y_su_nota(): void
    {
        $this->detalle($this->crearInterno(), $this->tallerDe('Mono Branding', [], 'pro', 'mensual'))
            ->assertSeeInOrder(['Plan actual', 'Crokis Pro · Taller', 'Q 349 / mes', 'Pedidos y usuarios ilimitados. Se factura mensual.']);

        $this->detalle($this->crearInterno(), $this->tallerDe('Uniformes del Sur', [], 'pro', 'anual'))
            ->assertSee('Se factura anual.');
    }

    public function test_el_plan_gratis_dice_sus_limites(): void
    {
        $this->detalle($this->crearInterno(), $this->tallerDe('Rotulación Pérez'))
            ->assertSeeInOrder(['Plan actual', 'Plan gratis', 'Q 0 / mes', 'Hasta 20 pedidos por mes y 2 usuarios. Sin facturas.']);
    }

    public function test_una_prueba_dice_cuantos_dias_le_quedan(): void
    {
        $this->detalle($this->crearInterno(), $this->tallerDe('Bordados Xela', [], 'pro', 'prueba'))
            ->assertSeeInOrder(['Crokis Pro · Taller', 'Prueba · 18 días', 'Prueba sin costo. Al terminar hay que definir si pasa a plan de pago o al gratis.']);
    }

    public function test_un_taller_sin_suscripcion_vigente_lo_dice_y_deja_asignarle_un_plan(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $taller->suscripciones()->update(['vigente' => false]);

        $this->detalle($this->crearInterno(), $taller)
            ->assertSee('Sin plan')
            ->assertSee('Este taller no tiene una suscripción vigente.')
            ->assertSee('Cambiar plan');
    }

    public function test_el_uso_cuenta_solo_lo_de_ese_taller(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $otro = $this->tallerDe('Bordados Xela');

        // Del taller: 2 pedidos de este mes (más uno del mes pasado y uno descartado), 2 máquinas (más una eliminada), 3 servicios y 4 clientes.
        $this->pedido($taller);
        $this->pedido($taller);
        $this->pedido($taller)->forceFill(['created_at' => now()->subMonth()])->save();
        $this->pedido($taller, [], 'borrador');
        $this->maquina($taller, 'serigrafia', 40);
        $this->maquina($taller, 'bordado', 40)->delete();
        $this->maquina($taller, 'dtf', 40);
        $this->servicios($taller, 3);
        foreach (range(1, 3) as $n) {
            Cliente::query()->create(['taller_id' => $taller->getKey(), 'nombre' => "Cliente {$n}", 'telefono' => '5550 1001']);
        }

        // Del otro taller, para que no se mezclen.
        $this->pedido($otro);
        $this->maquina($otro, 'serigrafia', 40);
        $this->servicios($otro, 7);
        foreach (range(1, 9) as $n) {
            Cliente::query()->create(['taller_id' => $otro->getKey(), 'nombre' => "Otro {$n}", 'telefono' => '5550 1001']);
        }

        $uso = collect($this->detalle($this->crearInterno(), $taller)->viewData('ficha')->uso)->pluck('valor', 'etiqueta');

        $this->assertSame(
            ['Pedidos este mes' => 2, 'Máquinas registradas' => 2, 'Servicios en catálogo' => 3, 'Clientes guardados' => 4],
            $uso->all(),
            'Los 3 clientes creados más el cliente que crean los pedidos.',
        );
    }

    public function test_la_actividad_reciente_es_la_de_este_taller_con_lo_ultimo_primero(): void
    {
        $taller = $this->tallerDe('Mono Branding');
        $otro = $this->tallerDe('Bordados Xela');

        $this->registro($taller, 'pedido.creado', 'Registró el pedido PD-1052', 'Marta Cifuentes', now()->subMinutes(12));
        $this->registro($taller, 'soporte.ticket_abierto', 'Abrió el ticket #482', 'Paolo López', now()->subHours(3));
        $this->registro($taller, 'impersonacion.iniciada', 'Julio Mendoza entró como este taller', null, '2026-08-28 10:14:00');
        $this->registro($otro, 'pedido.creado', 'Registró un pedido de otro taller', 'Elena Cocón');

        $ficha = $this->detalle($this->crearInterno(), $taller)
            ->assertSeeInOrder(['Registró el pedido PD-1052', 'Hace 12 minutos · Marta Cifuentes', 'Abrió el ticket #482', 'Hace 3 horas · Paolo López', 'Julio Mendoza entró como este taller', '28 ago, 10:14 AM · automático'])
            ->assertDontSee('otro taller')
            ->viewData('ficha');

        $this->assertSame(['pedido', 'ticket', 'ojo'], array_map(static fn ($evento): string => $evento->tipo, $ficha->actividad));
    }

    public function test_la_actividad_muestra_solo_los_cinco_eventos_mas_recientes(): void
    {
        $taller = $this->tallerDe('Mono Branding');

        foreach (range(1, 7) as $n) {
            $this->registro($taller, 'pedido.creado', "Evento número {$n}", 'Marta', now()->subHours($n));
        }

        $this->detalle($this->crearInterno(), $taller)->assertSee('Evento número 5')->assertDontSee('Evento número 6');
    }

    public function test_sin_actividad_lo_dice(): void
    {
        $this->detalle($this->crearInterno(), $this->tallerDe('Mono Branding'))->assertSee('Todavía no hay actividad registrada.');
    }

    public function test_cada_evento_de_la_bitacora_lleva_su_icono(): void
    {
        $tipo = fn (string $evento): string => EventoDeActividad::tipoDe($evento);

        $this->assertSame('talleres', $tipo('taller.creado'));
        $this->assertSame('pausa', $tipo('taller.suspendido'));
        $this->assertSame('check', $tipo('taller.reactivado'));
        $this->assertSame('plan', $tipo('taller.plan_cambiado'));
        $this->assertSame('sobre', $tipo('taller.enlace_reenviado'));
        $this->assertSame('usuarios', $tipo('usuario.invitado'));
        $this->assertSame('check', $tipo('usuario.activado'));
        $this->assertSame('ojo', $tipo('impersonacion.terminada'));
        $this->assertSame('pedido', $tipo('pedido.creado'));
        $this->assertSame('ticket', $tipo('ticket.abierto'));
        $this->assertSame('check', $tipo('factura.pagada'));
    }

    public function test_un_taller_activo_sin_ingresar_hace_dos_semanas_lleva_un_aviso(): void
    {
        $this->detalle($this->crearInterno(), $this->tallerDe('Rotulación Pérez', ['ultima_actividad_at' => now()->subDays(21)]))
            ->assertSee('Sin ingresar desde hace 21 días. Puede que necesite acompañamiento.');

        $this->detalle($this->crearInterno(), $this->tallerDe('Mono Branding', ['ultima_actividad_at' => now()->subDays(13)]))
            ->assertDontSee('Sin ingresar desde hace');
    }

    public function test_un_taller_pendiente_dice_hace_cuanto_se_envio_el_enlace(): void
    {
        $this->detalle($this->crearInterno(), $this->tallerPendiente('Textiles Mixco', 2))
            ->assertSee('Invitación pendiente')
            ->assertSee('Este taller todavía no activa su cuenta. Le enviamos el enlace hace 2 días.');

        $this->detalle($this->crearInterno(), $this->tallerPendiente('Promocionales Antigua', 0))
            ->assertSee('Le enviamos el enlace hoy.');

        $this->detalle($this->crearInterno(), $this->tallerPendiente('Otro Taller', 1))
            ->assertSee('hace 1 día.');
    }

    public function test_un_taller_suspendido_lo_dice_con_su_motivo(): void
    {
        $taller = $this->tallerDe('Serigrafía La Ceiba', ['estado' => EstadoTaller::Suspendido, 'motivo_suspension' => '9 días sin activar la cuenta']);

        $this->detalle($this->crearInterno(), $taller)
            ->assertSee('Suspendido')
            ->assertSee('Taller suspendido: su equipo no puede entrar hasta que lo reactivés. Motivo: 9 días sin activar la cuenta')
            ->assertSee('Reactivar taller')
            ->assertDontSee('Suspender taller');
    }

    private function servicios(Taller $taller, int $cantidad): void
    {
        $categoria = Categoria::query()->create(['taller_id' => $taller->getKey(), 'tecnica_id' => $this->tecnica('serigrafia')->getKey(), 'nombre' => 'Serigrafía', 'orden' => 0]);

        foreach (range(1, $cantidad) as $n) {
            Servicio::query()->create(['taller_id' => $taller->getKey(), 'categoria_id' => $categoria->getKey(), 'nombre' => "Servicio {$n}", 'tipo_producto' => 'otro', 'dias_produccion' => 5, 'cantidad_minima' => 12]);
        }
    }
}
