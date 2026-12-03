<?php

namespace Tests\Feature\Demo;

use App\Enums\ClaveRol;
use App\Enums\EstadoDeInsumo;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoPedido;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\RangoDeReporte;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Servicio;
use App\Models\Finanzas\Pago;
use App\Models\Inventario\Insumo;
use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\Ticket;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use App\Services\Finanzas\SaldoDePedidos;
use App\Services\Reportes\ReporteDelTaller;
use App\Services\Taller\ResumenDelTaller;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoVisonDigitalSeeder;
use Database\Seeders\VisonDigital\CatalogoCorporativo;
use Database\Seeders\VisonDigital\Cobros;
use Database\Seeders\VisonDigital\Nit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * La demostración de «Visón Digital»: cuatro sucursales (cuatro talleres) con su
 * equipo, catálogo, clientes, pedidos, cobros, producción e inventario. Reloj
 * fijo en el jueves 3 de diciembre de 2026, 12:00 (hora de Guatemala).
 */
class DemoVisonDigitalSeederTest extends TestCase
{
    private const SUCURSALES = ['zona10', 'mixco', 'villanueva', 'xela'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-03 12:00:00');
        // El arte de ejemplo se escribe en el disco privado: la prueba no deja archivos.
        Storage::fake('local');
    }

    private function sembrar(): void
    {
        $this->seed(DemoVisonDigitalSeeder::class);
    }

    private function taller(string $clave): Taller
    {
        return Taller::query()->where('nombre', DemoVisonDigitalSeeder::SUCURSALES[$clave]['taller']['nombre'])->sole();
    }

    private function persona(string $local): Usuario
    {
        return Usuario::query()->where('correo', "{$local}@visondigital.demo")->sole();
    }

    /**
     * @return list<string> los nombres de las tablas que dependen de un taller y que la siembra llena
     */
    private function tablasDeLaSiembra(): array
    {
        return [
            'ventas.clientes', 'ventas.pedidos', 'ventas.pedido_items', 'ventas.pedido_historial', 'ventas.mockups', 'ventas.archivos_arte',
            'ventas.precios_cliente', 'produccion.maquinas', 'produccion.programaciones', 'produccion.capacidades_tecnica',
            'catalogo.categorias', 'catalogo.servicios', 'catalogo.escalas_precio', 'finanzas.pagos', 'finanzas.gastos',
            'logistica.envios', 'logistica.envio_historial', 'inventario.insumos', 'inventario.movimientos', 'soporte.tickets',
            'soporte.mensajes', 'plataforma.suscripciones', 'plataforma.facturas', 'plataforma.metodos_pago', 'plataforma.taller_horarios',
            'comunicacion.plantillas_mensaje', 'comunicacion.notificaciones', 'auditoria.registros',
        ];
    }

    /**
     * @return array<string, int>
     */
    private function conteos(): array
    {
        $conteos = [
            'talleres' => Taller::query()->count(),
            'usuarios' => Usuario::query()->count(),
            'membresias' => Membresia::query()->count(),
        ];

        foreach ($this->tablasDeLaSiembra() as $tabla) {
            $conteos[$tabla] = DB::table($tabla)->count();
        }

        return $conteos;
    }

    public function test_crea_las_cuatro_sucursales_listas_para_trabajar(): void
    {
        $this->sembrar();

        $this->assertSame(4, Taller::query()->count());

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);

            $this->assertSame(EstadoTaller::Activo, $taller->estado);
            $this->assertNotNull($taller->onboarding_completado_at, 'El alta está completa.');
            $this->assertSame('America/Guatemala', $taller->zona_horaria);
            $this->assertSame('incluido', $taller->iva_modo);
            $this->assertMatchesRegularExpression('/^[25]\d{3} \d{4}$/', $taller->telefono);
            $this->assertTrue(Nit::esValido($taller->nit));
            $this->assertCount(7, $taller->horarios);
            $this->assertFalse((bool) $taller->horarios->last()->abierto, 'El domingo cierra.');
            $this->assertGreaterThan(0, $taller->horarios->first()->horas_produccion);
        }
    }

    public function test_el_equipo_tiene_sus_roles_en_cada_sucursal(): void
    {
        $this->sembrar();

        $direccion = $this->persona('direccion');
        $membresias = Membresia::query()->with('rol', 'taller')->where('usuario_id', $direccion->id)->get();

        $this->assertCount(4, $membresias);
        $this->assertSame([ClaveRol::Dueno->value], $membresias->pluck('rol.clave')->unique()->all());
        $this->assertTrue($membresias->every(fn (Membresia $membresia): bool => $membresia->es_principal && $membresia->estado === EstadoMembresia::Activo));

        $regional = Membresia::query()->with('rol', 'taller')->where('usuario_id', $this->persona('regional')->id)->get();
        $this->assertEqualsCanonicalizing(
            [$this->taller('zona10')->id, $this->taller('mixco')->id, $this->taller('villanueva')->id],
            $regional->pluck('taller_id')->all(),
        );
        $this->assertSame([ClaveRol::Gerente->value], $regional->pluck('rol.clave')->unique()->all());

        // Una persona de Ventas trabaja en dos sucursales.
        $compartida = Membresia::query()->with('rol')->where('usuario_id', $this->persona('ventas1.zona10')->id)->get();
        $this->assertEqualsCanonicalizing([$this->taller('zona10')->id, $this->taller('mixco')->id], $compartida->pluck('taller_id')->all());
        $this->assertSame([ClaveRol::Ventas->value], $compartida->pluck('rol.clave')->unique()->all());

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $roles = Membresia::query()->with('rol')->where('taller_id', $taller->id)->get()->countBy('rol.clave');

            // Dirección, uno o dos con gerencia (la regional), dos o más de Ventas y dos operarios.
            $this->assertSame(1, $taller->membresias()->where('es_principal', true)->count());
            $this->assertSame(1, $roles[ClaveRol::Dueno->value]);
            $this->assertGreaterThanOrEqual(2, $roles[ClaveRol::Ventas->value]);
            $this->assertSame(2, $roles[ClaveRol::Operario->value]);
            $this->assertSame($clave === 'xela' ? 1 : 2, $roles[ClaveRol::Gerente->value]);
            $this->assertNotNull($this->persona("gerencia.{$clave}"));
        }
    }

    public function test_las_cuentas_estan_activas_con_la_contrasena_de_demostracion(): void
    {
        $this->sembrar();

        $cuentas = Usuario::query()->where('correo', 'like', '%@visondigital.demo')->get();

        $this->assertCount(22, $cuentas);

        foreach ($cuentas as $cuenta) {
            $this->assertSame(EstadoUsuario::Activo, $cuenta->estado, $cuenta->correo);
            $this->assertTrue($cuenta->esDeTaller());
            $this->assertTrue(Hash::check('CrokisDemo2026', $cuenta->password), $cuenta->correo);
            $this->assertNotNull($cuenta->password_cambiada_at, "{$cuenta->correo} no debería pedir cambio de contraseña.");
            $this->assertNotNull($cuenta->ultimo_ingreso_at);
            $this->assertMatchesRegularExpression('/^5\d{3} \d{4}$/', $cuenta->telefono);
        }

        $this->assertSame(0, Membresia::query()->where('estado', '!=', EstadoMembresia::Activo)->count());
        $this->assertSame(0, Membresia::query()->whereNull('ultimo_acceso_at')->count());
    }

    public function test_cada_sucursal_tiene_su_suscripcion_multitaller_al_dia(): void
    {
        $this->sembrar();

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $suscripcion = $taller->suscripcionVigente()->with('plan')->sole();

            $this->assertSame('multi', $suscripcion->plan->clave);
            $this->assertSame('mensual', $suscripcion->ciclo);
            $this->assertSame(EstadoSuscripcion::AlDia, $suscripcion->estado);
            $this->assertSame($suscripcion->plan->precio_mensual_centavos, $suscripcion->monto_centavos);
            $this->assertSame('2026-12-18', $suscripcion->proximo_cobro_el->toDateString());

            $facturas = Factura::query()->where('taller_id', $taller->id)->orderBy('fecha')->get();
            $this->assertCount(3, $facturas);

            foreach ($facturas as $factura) {
                $this->assertSame('pagada', $factura->estado);
                $this->assertSame($factura->subtotal_centavos + $factura->iva_centavos, $factura->total_centavos);
                $this->assertSame((int) round($factura->subtotal_centavos * 0.12), $factura->iva_centavos);
                $this->assertSame($suscripcion->plan->precio_mensual_centavos, $factura->subtotal_centavos);
                $this->assertGreaterThanOrEqual($factura->periodo_inicia_el, $factura->periodo_termina_el);
            }

            // Lo último facturado cubre hasta el día antes del próximo cobro.
            $this->assertSame($suscripcion->proximo_cobro_el->toDateString(), $facturas->last()->periodo_termina_el->addDay()->toDateString());

            // Un periodo de cobro detrás del otro, sin huecos ni solapes.
            $this->assertSame(
                $facturas[0]->periodo_termina_el->addDay()->toDateString(),
                $facturas[1]->periodo_inicia_el->toDateString(),
            );
            $this->assertCount(1, $taller->metodosPago);
        }
    }

    public function test_siembra_las_cifras_de_cada_sucursal(): void
    {
        $this->sembrar();

        $esperado = [
            // pedidos, clientes, servicios, máquinas, insumos
            'zona10' => [[70, 90], [30, 36], 14, [6, 8], [10, 14]],
            'mixco' => [[45, 60], [20, 36], 8, [5, 8], [10, 14]],
            'villanueva' => [[40, 55], [20, 36], 6, [4, 8], [10, 14]],
            'xela' => [[25, 35], [20, 36], 8, [4, 8], [10, 14]],
        ];

        foreach ($esperado as $clave => [$pedidos, $clientes, $servicios, $maquinas, $insumos]) {
            $taller = $this->taller($clave);

            $this->assertBetween($pedidos, Pedido::query()->where('taller_id', $taller->id)->count(), "pedidos de {$clave}");
            $this->assertBetween($clientes, Cliente::query()->where('taller_id', $taller->id)->count(), "clientes de {$clave}");
            $this->assertSame($servicios, Servicio::query()->where('taller_id', $taller->id)->count(), "servicios de {$clave}");
            $this->assertBetween($maquinas, Maquina::query()->where('taller_id', $taller->id)->count(), "máquinas de {$clave}");
            $this->assertBetween($insumos, Insumo::query()->where('taller_id', $taller->id)->count(), "insumos de {$clave}");
            $this->assertBetween([10, 15], DB::table('finanzas.gastos')->where('taller_id', $taller->id)->whereNull('anulado_at')->count(), "gastos de {$clave}");
        }

        // La matriz es la más grande y Villa Nueva tiene máquinas de menos para lo que vende.
        $this->assertGreaterThan(
            Pedido::query()->where('taller_id', $this->taller('mixco')->id)->count(),
            Pedido::query()->where('taller_id', $this->taller('zona10')->id)->count(),
        );
    }

    /**
     * @param  array{0: int, 1: int}  $rango
     */
    private function assertBetween(array $rango, int $valor, string $mensaje = ''): void
    {
        $this->assertGreaterThanOrEqual($rango[0], $valor, $mensaje);
        $this->assertLessThanOrEqual($rango[1], $valor, $mensaje);
    }

    public function test_correrlo_dos_veces_no_duplica_nada(): void
    {
        $this->sembrar();
        $primera = $this->conteos();

        $this->sembrar();

        $this->assertSame($primera, $this->conteos());
        $this->assertSame(4, Taller::query()->where('nombre', 'like', 'Visón Digital%')->count());
        $this->assertSame(22, Usuario::query()->count());
    }

    public function test_una_segunda_corrida_devuelve_el_acceso_que_faltaba_sin_resembrar(): void
    {
        $this->sembrar();
        $pedidos = Pedido::query()->count();
        $taller = $this->taller('xela');

        Membresia::query()->where('taller_id', $taller->id)->where('usuario_id', $this->persona('operario2.xela')->id)->delete();

        $this->sembrar();

        $this->assertSame($pedidos, Pedido::query()->count());
        $this->assertTrue(Membresia::query()->where('taller_id', $taller->id)->where('usuario_id', $this->persona('operario2.xela')->id)->exists());
    }

    /**
     * Desde cualquier día de la semana y a cualquier hora los datos son coherentes: la demostración
     * se corre el día que se necesite.
     *
     * @return array<string, array{0: string}>
     */
    public static function momentos(): array
    {
        return [
            'jueves al mediodía' => ['2026-12-03 12:00:00'],
            'lunes temprano' => ['2026-12-07 06:30:00'],
            'sábado por la tarde' => ['2026-12-05 16:45:00'],
            'domingo en la noche' => ['2026-12-06 22:10:00'],
            'primer día del mes' => ['2027-01-01 09:00:00'],
        ];
    }

    #[DataProvider('momentos')]
    public function test_totales_saldos_y_correlativos_son_coherentes(string $momento): void
    {
        $this->travelTo($momento);
        $this->sembrar();

        $ahora = CarbonImmutable::now('America/Guatemala');
        $pagadosDeMas = 0;

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $pedidos = Pedido::query()->where('taller_id', $taller->id)->with('items')->orderBy('numero')->get();

            // Correlativos únicos, desde PD-1001 y sin saltos; el taller sigue por encima del mayor.
            $numeros = $pedidos->pluck('numero');
            $this->assertSame(range(1001, 1000 + $pedidos->count()), $numeros->all(), $clave);
            $this->assertSame($numeros->max() + 1, (int) $taller->siguiente_numero_pedido, $clave);

            $saldos = app(SaldoDePedidos::class)->deVarios($pedidos);

            foreach ($pedidos as $pedido) {
                $suma = $pedido->items->sum(fn ($renglon): int => $renglon->cantidad * $renglon->precioAplicadoCentavos());
                $this->assertSame($suma, $pedido->total_centavos, "{$clave} PD-{$pedido->numero}: el total es la suma de sus renglones");
                $this->assertGreaterThan(0, $pedido->total_centavos);
                $this->assertGreaterThanOrEqual(0, $saldos[$pedido->id]->saldoCentavos(), "{$clave} PD-{$pedido->numero}: saldo negativo");

                $pagado = (int) Pago::query()->vigentes()->where('pedido_id', $pedido->id)->sum('monto_centavos');
                $pagadosDeMas += $pagado > $pedido->total_centavos ? 1 : 0;

                if (in_array($pedido->estado, EstadoPedido::descartados(), true)) {
                    $this->assertSame(0, $pagado, "{$clave} PD-{$pedido->numero}: un borrador o rechazado no se cobra");
                }

                // Ningún pedido nace en el futuro ni se entrega antes de crearse.
                $this->assertLessThanOrEqual($ahora, $pedido->created_at);
                $this->assertTrue($pedido->entregado_at === null || ($pedido->entregado_at >= $pedido->created_at && $pedido->entregado_at <= $ahora));
                $this->assertSame($pedido->estado === EstadoPedido::EntregadoEnTaller, $pedido->entregado_at !== null);
            }
        }

        $this->assertSame(1, $pagadosDeMas, 'Solo el cobro dejado a propósito pasa del total.');
        $this->assertSame(
            Cobros::SOBREPAGO_CENTAVOS,
            (int) DB::table('finanzas.pagos as g')->join('ventas.pedidos as p', 'p.id', '=', 'g.pedido_id')->whereNull('g.anulado_at')
                ->groupBy('p.id', 'p.total_centavos')->havingRaw('sum(g.monto_centavos) > p.total_centavos')
                ->selectRaw('sum(g.monto_centavos) - p.total_centavos as exceso')->value('exceso'),
        );

        // Nada ocurre en el futuro: ni el historial, ni los mockups, ni los cobros, ni los movimientos, ni los avisos.
        $hasta = $ahora->toIso8601String();
        $this->assertSame(0, DB::table('ventas.pedido_historial')->where('ocurrido_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('ventas.mockups')->where(fn ($consulta) => $consulta->where('enviado_at', '>', $hasta)->orWhere('aprobado_at', '>', $hasta))->count());
        $this->assertSame(0, DB::table('finanzas.pagos')->where('fecha', '>', $ahora->toDateString())->count());
        $this->assertSame(0, DB::table('inventario.movimientos')->where('ocurrido_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('logistica.envio_historial')->where('ocurrido_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('comunicacion.notificaciones')->where('created_at', '>', $hasta)->count());
        $this->assertSame(0, DB::table('ventas.pedido_historial as h')->join('ventas.pedidos as p', 'p.id', '=', 'h.pedido_id')->whereColumn('h.ocurrido_at', '<', 'p.created_at')->count());
        // Y ningún trabajo cae en domingo, cuando el taller cierra.
        $this->assertSame(0, DB::table('produccion.programaciones')->whereRaw('extract(isodow from fecha) = 7')->count());
    }

    public function test_los_pedidos_en_marcha_tienen_lo_que_el_flujo_exige(): void
    {
        $this->sembrar();

        // Un servicio que pide mockup no entra a producción sin uno aprobado.
        $sinMockup = DB::table('ventas.pedidos as p')
            ->whereIn('p.estado', ['en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller'])
            ->whereExists(fn ($consulta) => $consulta->from('ventas.pedido_items as i')->join('catalogo.servicios as s', 's.id', '=', 'i.servicio_id')
                ->whereColumn('i.pedido_id', 'p.id')->where('s.requiere_mockup', true))
            ->whereNotExists(fn ($consulta) => $consulta->from('ventas.mockups as m')->whereColumn('m.pedido_id', 'p.id')->where('m.estado', 'aprobado'))
            ->count();
        $this->assertSame(0, $sinMockup);

        // Un pedido a domicilio listo para entregar o entregado tiene su envío, y solo esos.
        $this->assertSame(0, DB::table('ventas.pedidos as p')->where('p.forma_entrega', 'domicilio')->whereIn('p.estado', ['listo_para_entregar', 'entregado_en_taller'])
            ->whereNotExists(fn ($consulta) => $consulta->from('logistica.envios as e')->whereColumn('e.pedido_id', 'p.id'))->count());
        $this->assertSame(0, DB::table('logistica.envios as e')->join('ventas.pedidos as p', 'p.id', '=', 'e.pedido_id')
            ->where(fn ($consulta) => $consulta->where('p.forma_entrega', '!=', 'domicilio')->orWhereNotIn('p.estado', ['listo_para_entregar', 'entregado_en_taller']))->count());
        $this->assertSame(0, DB::table('logistica.envios as e')->join('ventas.pedidos as p', 'p.id', '=', 'e.pedido_id')
            ->where('p.estado', 'entregado_en_taller')->where('e.fase', '!=', 'entregado')->count());
        // Un envío nacional con guía desde «Guía generada».
        $this->assertSame(0, DB::table('logistica.envios')->where('modo', 'nacional')->whereIn('fase', ['guia_generada', 'recolectado', 'en_transito', 'entregado'])->whereNull('guia')->count());
        // Hay envíos en más de una fase.
        $this->assertGreaterThanOrEqual(4, DB::table('logistica.envios')->distinct()->count('fase'));

        // El operario principal de cada sucursal tiene tareas pendientes en Producción.
        foreach (self::SUCURSALES as $clave) {
            $operario = $this->persona("operario1.{$clave}");
            $pendientes = DB::table('produccion.programaciones')->where('responsable_id', $operario->id)->whereIn('estado', ['pendiente', 'en_curso'])->count();
            $this->assertGreaterThan(0, $pendientes, "{$clave}: sin tareas para el operario");
        }

        // Todos los estados del flujo están representados en la demostración.
        foreach (['recibido', 'aprobado', 'en_produccion', 'listo', 'listo_para_entregar', 'entregado_en_taller', 'borrador', 'rechazado'] as $estado) {
            $this->assertTrue(Pedido::query()->where('estado', $estado)->exists(), $estado);
        }

        // Mockups en los tres estados, arte descargable y precios especiales de las cadenas.
        $this->assertSame(['aprobado', 'esperando_aprobacion', 'rechazado'], DB::table('ventas.mockups')->distinct()->orderBy('estado')->pluck('estado')->all());
        $this->assertGreaterThan(0, DB::table('ventas.archivos_arte')->count());
        Storage::disk('local')->assertExists(DB::table('ventas.archivos_arte')->value('ruta'));
        $this->assertGreaterThan(0, DB::table('ventas.pedido_items')->whereNotNull('precio_especial_centavos')->count());
        $this->assertGreaterThan(0, DB::table('finanzas.pagos')->whereNotNull('anulado_at')->count());
    }

    public function test_no_toca_a_los_otros_talleres(): void
    {
        $otro = $this->crearTaller(['nombre' => 'Mono Branding']);
        $cliente = Cliente::query()->create(['taller_id' => $otro->id, 'nombre' => 'Colegio Belén', 'telefono' => '5548 2210']);
        $otro->forceFill(['siguiente_numero_pedido' => 1020])->save();
        $usuarios = Usuario::query()->count();
        $membresias = Membresia::query()->where('taller_id', $otro->id)->count();

        $this->sembrar();

        $this->assertSame(5, Taller::query()->count());
        $this->assertSame(1, Cliente::query()->where('taller_id', $otro->id)->count());
        $this->assertSame($cliente->id, Cliente::query()->where('taller_id', $otro->id)->value('id'));
        $this->assertSame($membresias, Membresia::query()->where('taller_id', $otro->id)->count());
        $this->assertSame(1020, (int) $otro->fresh()->siguiente_numero_pedido);
        $this->assertSame($usuarios + 22, Usuario::query()->count());

        foreach (['ventas.pedidos', 'catalogo.servicios', 'produccion.maquinas', 'inventario.insumos', 'finanzas.pagos', 'finanzas.gastos', 'soporte.tickets', 'comunicacion.notificaciones'] as $tabla) {
            $this->assertSame(0, DB::table($tabla)->where('taller_id', $otro->id)->count(), $tabla);
        }

        // Y sigue sin pisar a quien ya existe: una persona con el mismo correo conserva su contraseña.
        $this->assertSame(0, Usuario::query()->where('correo', 'like', '%@visondigital.demo')->where('tipo', '!=', 'taller')->count());
    }

    public function test_no_pisa_a_una_persona_que_ya_existia(): void
    {
        $previa = Usuario::factory()->create(['correo' => 'direccion@visondigital.demo', 'nombre' => 'Otra Persona'])->refresh();
        $contrasena = $previa->password;

        $this->sembrar();

        $previa->refresh();
        $this->assertSame('Otra Persona', $previa->nombre);
        $this->assertSame($contrasena, $previa->password);
        $this->assertSame(4, Membresia::query()->where('usuario_id', $previa->id)->count());
    }

    public function test_las_alertas_de_cada_sucursal_estan_donde_corresponden(): void
    {
        $this->sembrar();

        $hoy = CarbonImmutable::now('America/Guatemala')->toDateString();
        $atrasados = [];
        $porReponer = [];

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $atrasados[$clave] = Pedido::query()->where('taller_id', $taller->id)->pendientesDeEntrega()->whereDate('fecha_entrega', '<', $hoy)->count();
            $porReponer[$clave] = Insumo::query()->where('taller_id', $taller->id)->porReponer()->count();
        }

        $this->assertBetween([6, 10], $atrasados['villanueva'], 'Villa Nueva tiene varios pedidos atrasados.');
        $this->assertSame(['zona10' => 2, 'mixco' => 1, 'xela' => 1], array_diff_key($atrasados, ['villanueva' => 1]));
        $this->assertBetween([3, 4], $porReponer['xela'], 'Quetzaltenango tiene el stock bajo.');
        $this->assertBetween([1, 2], $porReponer['villanueva']);
        $this->assertSame(0, $porReponer['zona10']);

        // Entre los insumos de Quetzaltenango hay uno agotado.
        $this->assertTrue(Insumo::query()->where('taller_id', $this->taller('xela')->id)->get()->contains(fn (Insumo $insumo): bool => $insumo->estado() === EstadoDeInsumo::Agotado));

        // Villa Nueva está sobrecargada: en alguna semana tiene programadas más horas de serigrafía de las que dan sus máquinas.
        $villaNueva = $this->taller('villanueva');
        $capacidad = (int) Maquina::query()->where('taller_id', $villaNueva->id)->where('activa', true)
            ->whereHas('tecnica', fn ($consulta) => $consulta->where('clave', 'serigrafia'))->get()->sum(fn (Maquina $maquina): int => $maquina->horas_por_semana * $maquina->cantidad);
        $semanas = DB::table('produccion.programaciones as g')->join('produccion.maquinas as m', 'm.id', '=', 'g.maquina_id')->join('catalogo.tecnicas as t', 't.id', '=', 'm.tecnica_id')
            ->where('g.taller_id', $villaNueva->id)->where('t.clave', 'serigrafia')->where('g.estado', '!=', 'terminada')
            ->selectRaw("date_trunc('week', g.fecha) as semana, sum(g.horas) as horas")->groupBy('semana')->pluck('horas')->map(fn ($horas): int => (int) $horas);
        $this->assertGreaterThan($capacidad, $semanas->max());

        // Hay tickets abiertos de dos sucursales y avisos en la campana de la gerencia.
        $this->assertEqualsCanonicalizing(
            [$this->taller('villanueva')->id, $this->taller('xela')->id],
            Ticket::query()->where('estado', '!=', 'resuelto')->pluck('taller_id')->all(),
        );

        foreach (self::SUCURSALES as $clave) {
            $this->assertGreaterThan(0, DB::table('comunicacion.notificaciones')->where('taller_id', $this->taller($clave)->id)->where('usuario_id', $this->persona("gerencia.{$clave}")->id)->whereNull('leida_at')->count(), $clave);
        }
    }

    public function test_cada_taller_solo_ve_sus_pedidos(): void
    {
        $this->sembrar();

        $mixco = $this->taller('mixco');
        $zona10 = $this->taller('zona10');
        $pedidosMixco = Pedido::query()->where('taller_id', $mixco->id)->count();
        $pedidoDeZona10 = Pedido::query()->where('taller_id', $zona10->id)->firstOrFail();
        $pedidoDeMixco = Pedido::query()->where('taller_id', $mixco->id)->firstOrFail();
        $gerenteDeMixco = $this->persona('gerencia.mixco');
        $uuidDeZona10 = $pedidoDeZona10->uuid;
        $uuidDeMixco = $pedidoDeMixco->uuid;

        // Quien trabaja en Mixco ve solo lo de Mixco, por el scope de Eloquent y por la base de datos.
        $this->trabajarEn($mixco, $gerenteDeMixco);
        $this->assertSame($pedidosMixco, Pedido::query()->count());
        $this->assertSame($pedidosMixco, DB::table('ventas.pedidos')->count());
        $this->assertSame(0, Pedido::query()->withoutGlobalScopes()->where('taller_id', $zona10->id)->count());
        $this->assertSame([], DB::table('ventas.pedido_items')->where('taller_id', $zona10->id)->pluck('id')->all());
        $this->assertSame([], DB::table('finanzas.pagos')->where('taller_id', $zona10->id)->pluck('id')->all());
        $this->assertSame([$mixco->id], DB::table('catalogo.servicios')->distinct()->pluck('taller_id')->all());
        $this->assertSame([$mixco->id], DB::table('inventario.insumos')->distinct()->pluck('taller_id')->all());
        $this->assertSame([$mixco->id], DB::table('produccion.programaciones')->distinct()->pluck('taller_id')->all());

        // Y al revés: en Zona 10 no se ve nada de Mixco, aunque la misma Dirección General dirija las dos.
        $this->trabajarEn($zona10, $this->persona('direccion'));
        $this->assertSame(Pedido::query()->count(), Pedido::query()->where('taller_id', $zona10->id)->count());
        $this->assertSame(0, Pedido::query()->withoutGlobalScopes()->where('taller_id', $mixco->id)->count());

        $this->contexto()->usarPlataforma();

        // Por la web: el pedido de otra sucursal no existe para quien trabaja en esta.
        $this->entrarComo($gerenteDeMixco, $mixco)->get(route('taller.pedidos.detalle', $uuidDeZona10))->assertNotFound();
        $this->entrarComo($gerenteDeMixco, $mixco)->get(route('taller.pedidos.detalle', $uuidDeMixco))->assertOk();
    }

    public function test_el_catalogo_es_el_mismo_en_las_cuatro_sucursales(): void
    {
        $this->sembrar();

        $esperado = [];

        foreach (CatalogoCorporativo::SERVICIOS as $nombre => $datos) {
            $esperado[$nombre] = [$datos[0], $datos[1], $datos[3], $datos[4], array_map(fn (array $escala): array => [$escala[0], $escala[1], $escala[2]], $datos[5])];
        }

        $porSucursal = [];

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $tecnicas = DemoVisonDigitalSeeder::SUCURSALES[$clave]['tecnicas'];
            $servicios = Servicio::query()->where('taller_id', $taller->id)->with(['categoria.tecnica', 'escalas'])->get()->keyBy('nombre');

            // Ofrece los servicios de las técnicas que trabaja, y solo esos.
            $debenEstar = array_keys(array_filter(CatalogoCorporativo::SERVICIOS, fn (array $datos): bool => in_array(CatalogoCorporativo::CATEGORIAS[$datos[0]], $tecnicas, true)));
            $this->assertEqualsCanonicalizing($debenEstar, $servicios->keys()->all(), $clave);

            foreach ($servicios as $nombre => $servicio) {
                $this->assertSame($esperado[$nombre][0], $servicio->categoria->nombre);
                $this->assertSame($esperado[$nombre][1], $servicio->tipo_producto);
                $this->assertSame($esperado[$nombre][2], $servicio->dias_produccion);
                $this->assertSame($esperado[$nombre][3], $servicio->cantidad_minima);
                $this->assertSame(
                    $esperado[$nombre][4],
                    $servicio->escalas->sortBy('desde')->map(fn ($escala): array => [$escala->desde, $escala->hasta, $escala->precio_centavos])->values()->all(),
                    "{$clave}: escalas de {$nombre}",
                );
                $this->assertContains($servicio->categoria->tecnica->clave, $tecnicas);
                // Entre Q 25 y Q 180 por pieza.
                $this->assertGreaterThanOrEqual(2500, $servicio->escalas->min('precio_centavos'), $nombre);
                $this->assertLessThanOrEqual(18000, $servicio->escalas->max('precio_centavos'), $nombre);
                $this->assertTrue($servicio->activo);
            }

            $porSucursal[$clave] = $servicios;
        }

        // Los servicios de un uniforme y de un corporativo piden mockup.
        $this->assertTrue((bool) $porSucursal['zona10']['Polo bordado en pecho']->requiere_mockup);
        $this->assertTrue((bool) $porSucursal['mixco']['Uniforme con vinil de corte']->requiere_mockup);
        $this->assertFalse((bool) $porSucursal['zona10']['Taza sublimada 11 oz']->requiere_mockup);

        // La matriz tiene todo el catálogo.
        $this->assertSame(count(CatalogoCorporativo::SERVICIOS), $porSucursal['zona10']->count());
        $this->assertSame(count(CatalogoCorporativo::CATEGORIAS), Categoria::query()->where('taller_id', $this->taller('zona10')->id)->count());
    }

    public function test_las_cadenas_son_clientes_con_registros_independientes_por_sucursal(): void
    {
        $this->sembrar();

        $porNombre = Cliente::query()->get()->groupBy('nombre');
        $repetidos = $porNombre->filter(fn ($registros): bool => $registros->pluck('taller_id')->unique()->count() > 1);

        $this->assertBetween([8, 10], $repetidos->count(), 'Clientes con el mismo nombre en varias sucursales.');

        foreach ($repetidos as $nombre => $registros) {
            // Un registro por taller, con su propio id y el mismo NIT de la empresa.
            $this->assertSame($registros->count(), $registros->pluck('taller_id')->unique()->count(), $nombre);
            $this->assertSame($registros->count(), $registros->pluck('id')->unique()->count(), $nombre);
            $this->assertCount(1, $registros->pluck('nit')->unique(), $nombre);
            $this->assertCount(1, $registros->pluck('forma_pago')->unique(), $nombre);
        }

        foreach ($porNombre->flatten() as $cliente) {
            $this->assertTrue($cliente->nit === 'CF' || Nit::esValido($cliente->nit), "{$cliente->nombre}: NIT {$cliente->nit}");
            $this->assertMatchesRegularExpression('/^[25]\d{3} \d{4}$/', $cliente->telefono);
        }

        // Hay empresas, colegios, equipos, instituciones y personas, y distintas formas de pago.
        $this->assertEqualsCanonicalizing(['empresa', 'colegio', 'evento', 'institucion', 'persona'], Cliente::query()->distinct()->pluck('tipo')->all());
        $this->assertGreaterThanOrEqual(4, Cliente::query()->distinct()->pluck('forma_pago')->count());

        // Los precios acordados con una cadena son los mismos en todas las sucursales.
        $precios = DB::table('ventas.precios_cliente as p')->join('ventas.clientes as c', 'c.id', '=', 'p.cliente_id')->join('catalogo.servicios as s', 's.id', '=', 'p.servicio_id')
            ->get(['c.nombre as cliente', 's.nombre as servicio', 'p.precio_centavos'])->groupBy(fn ($fila): string => $fila->cliente.'|'.$fila->servicio);
        $this->assertGreaterThan(0, $precios->count());
        $this->assertTrue($precios->every(fn ($filas): bool => $filas->pluck('precio_centavos')->unique()->count() === 1));
    }

    public function test_las_cifras_de_inicio_y_de_reportes_salen_sin_errores(): void
    {
        $this->sembrar();

        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $gerente = $this->persona("gerencia.{$clave}");
            $this->trabajarEn($taller, $gerente);

            $resumen = app(ResumenDelTaller::class)->para($taller, $gerente);

            $this->assertFalse($resumen->sinPedidos);
            $this->assertGreaterThan(0, $resumen->pedidosActivos);
            $this->assertNotNull($resumen->ingresos, $clave);
            $this->assertGreaterThan(0, $resumen->ingresos->mesCentavos + $resumen->ingresos->mesAnteriorCentavos, $clave);

            foreach ([RangoDeReporte::cases()[0], RangoDeReporte::cases()[2] ?? RangoDeReporte::cases()[0]] as $rango) {
                $reporte = app(ReporteDelTaller::class)->generar($taller, $rango, true);
                $this->assertNotNull($reporte, $clave);
            }
        }

        $this->contexto()->usarPlataforma();

        // Las pantallas de Inicio y de Pedidos abren para la Dirección General en cualquiera de sus sucursales.
        foreach (self::SUCURSALES as $clave) {
            $taller = $this->taller($clave);
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.inicio'))->assertOk();
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.pedidos'))->assertOk();
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.reportes'))->assertOk();
            $this->entrarComo($this->persona('direccion'), $taller)->get(route('taller.finanzas'))->assertOk();
        }
    }

    public function test_sin_los_catalogos_de_la_plataforma_los_siembra_y_no_falla(): void
    {
        DB::table('plataforma.planes')->where('clave', 'multi')->delete();

        $this->assertFalse(DB::table('plataforma.planes')->where('clave', 'multi')->exists());

        $this->sembrar();

        $this->assertTrue(DB::table('plataforma.planes')->where('clave', 'multi')->exists());
        $this->assertSame(4, Taller::query()->count());
    }

    public function test_se_corre_con_db_seed_y_en_menos_de_noventa_segundos(): void
    {
        $inicio = hrtime(true);

        $this->artisan('db:seed', ['--class' => DemoVisonDigitalSeeder::class])->assertSuccessful();

        $segundos = (hrtime(true) - $inicio) / 1e9;

        $this->assertSame(4, Taller::query()->count());
        $this->assertLessThan(90, $segundos);

        // La segunda vez avisa que ya estaba sembrada y no cambia nada.
        $conteos = $this->conteos();
        $this->artisan('db:seed', ['--class' => DemoVisonDigitalSeeder::class])->expectsOutputToContain('ya estaba sembrada')->assertSuccessful();
        $this->assertSame($conteos, $this->conteos());
    }

    public function test_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        (new DemoVisonDigitalSeeder)->run();
    }

    public function test_la_siembra_no_manda_correos_ni_avisos_fuera_de_la_campana(): void
    {
        Notification::fake();
        Mail::fake();

        $this->sembrar();

        Notification::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('comunicacion.envios_correo')->count());
    }
}
