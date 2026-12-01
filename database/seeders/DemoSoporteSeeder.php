<?php

namespace Database\Seeders;

use App\Enums\CanalDeTicket;
use App\Enums\ClaveRol;
use App\Enums\EstadoDeTicket;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoSuscripcion;
use App\Enums\EstadoTaller;
use App\Enums\EstadoUsuario;
use App\Enums\OrigenDeMensaje;
use App\Enums\PrioridadDeTicket;
use App\Enums\TemaDeTicket;
use App\Enums\TipoUsuario;
use App\Models\Plataforma\Plan;
use App\Models\Plataforma\Suscripcion;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Models\Soporte\MensajeTicket;
use App\Models\Soporte\Ticket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Los tickets de ejemplo del prototipo de Soporte del panel admin (#482,
 * #481, #480, #478, #476, #475, #474 y #473), de varios talleres, con su hilo,
 * su estado, su prioridad y quién los atiende.
 *
 * Es idempotente: un taller, una persona o un ticket se busca (por nombre,
 * correo o número) y, si ya existe, no se toca. La consola corre con ámbito de
 * plataforma, por eso cada fila lleva su `taller_id`. Nunca corre en producción.
 */
class DemoSoporteSeeder extends Seeder
{
    private const TALLER_BASE = 'Mono Branding';

    private const AUTOR_BASE = 'paolo@monobranding.gt';

    /**
     * Talleres que el prototipo menciona. Los que ya existen (por otra semilla)
     * no se modifican; los que faltan se crean con estos datos y su plan.
     *
     * @var array<string, array{departamento: string|null, zona: string|null, plan: string, ciclo: string}>
     */
    private const TALLERES = [
        self::TALLER_BASE => ['departamento' => 'Guatemala', 'zona' => 'Zona 9', 'plan' => 'pro', 'ciclo' => 'mensual'],
        'Uniformes del Sur' => ['departamento' => 'Escuintla', 'zona' => null, 'plan' => 'pro', 'ciclo' => 'mensual'],
        'Serigrafía El Quetzal' => ['departamento' => 'Guatemala', 'zona' => 'Zona 12', 'plan' => 'gratis', 'ciclo' => 'sin_cobro'],
        'Bordados Xela' => ['departamento' => 'Quetzaltenango', 'zona' => 'Centro', 'plan' => 'pro', 'ciclo' => 'prueba'],
        'Textiles Mixco' => ['departamento' => 'Guatemala', 'zona' => 'Mixco', 'plan' => 'gratis', 'ciclo' => 'sin_cobro'],
    ];

    /**
     * Quienes escriben los tickets: correo, nombre, taller, rol y estado en el taller.
     *
     * @var array<string, array{0: string, 1: string, 2: ClaveRol, 3: EstadoMembresia}>
     */
    private const PERSONAS = [
        self::AUTOR_BASE => ['Paolo López', self::TALLER_BASE, ClaveRol::Dueno, EstadoMembresia::Activo],
        'cecilia@uniformesdelsur.gt' => ['Cecilia Aguilar', 'Uniformes del Sur', ClaveRol::Dueno, EstadoMembresia::Activo],
        'oscar@serigrafiaelquetzal.gt' => ['Óscar Chávez', 'Serigrafía El Quetzal', ClaveRol::Gerente, EstadoMembresia::Activo],
        'rosa@serigrafiaelquetzal.gt' => ['Rosa Tzoc', 'Serigrafía El Quetzal', ClaveRol::Ventas, EstadoMembresia::Activo],
        'elena@bordadosxela.gt' => ['Elena Cocón', 'Bordados Xela', ClaveRol::Dueno, EstadoMembresia::Activo],
        'karla@textilesmixco.gt' => ['Karla Godínez', 'Textiles Mixco', ClaveRol::Ventas, EstadoMembresia::Pendiente],
    ];

    /**
     * Cada ticket: número, asunto, tema, estado, prioridad, canal, quién escribe
     * (correo), correo de quien lo atiende (nulo = sin asignar), minutos desde
     * que lo escribió el taller hasta ahora y el hilo: [origen, minutos después
     * del primer mensaje, texto].
     *
     * @var list<array{0: int, 1: string, 2: TemaDeTicket, 3: EstadoDeTicket, 4: PrioridadDeTicket, 5: CanalDeTicket, 6: string, 7: string|null, 8: int, 9: list<array{0: OrigenDeMensaje, 1: int, 2: string}>}>
     */
    private const TICKETS = [
        [
            482, 'No me deja agregar la bordadora nueva', TemaDeTicket::Produccion, EstadoDeTicket::Abierto,
            PrioridadDeTicket::Alta, CanalDeTicket::Hilo, 'paolo@monobranding.gt', null, 3 * 60,
            [
                [OrigenDeMensaje::Taller, 0, 'Buenos días. Compré una bordadora de 6 cabezas y al agregarla en Máquinas me sale error al guardar. Ya probé desde la compu y el celular.'],
                [OrigenDeMensaje::Taller, 3, 'Le pongo 6 cabezales, 12 hilos y 20×30 cm de área. Al darle Agregar máquina se queda pensando y no pasa nada.'],
            ],
        ],
        [
            481, '¿Cómo cobro el anticipo del 50% en un pedido?', TemaDeTicket::Cobros, EstadoDeTicket::EnProgreso,
            PrioridadDeTicket::Media, CanalDeTicket::Hilo, 'cecilia@uniformesdelsur.gt', 'ana@crokis.com', 5 * 60,
            [
                [OrigenDeMensaje::Taller, 0, 'Casi siempre cobramos la mitad al inicio. ¿Dónde registro ese anticipo para que el saldo quede pendiente?'],
                [OrigenDeMensaje::Crokis, 40, 'Buen día, Cecilia. En Finanzas le da a "Registrar pago", elige el pedido y toca el atajo "Anticipo 50%": el monto se llena solo y el saldo queda contra entrega.'],
                [OrigenDeMensaje::Taller, 65, 'Perfecto. ¿Y si el cliente abona menos de la mitad?'],
            ],
        ],
        [
            480, 'El cálculo de capacidad no cuadra con mis horas', TemaDeTicket::Produccion, EstadoDeTicket::EnProgreso,
            PrioridadDeTicket::Media, CanalDeTicket::Hilo, 'oscar@serigrafiaelquetzal.gt', 'julio@crokis.com', 20 * 60,
            [
                [OrigenDeMensaje::Taller, 0, 'Declaré 40 horas en el pulpo pero el sistema me dice que llevo 44 usadas y no me deja programar más. ¿Cómo lo ajusto?'],
                [OrigenDeMensaje::Crokis, 50, 'Ya lo estoy viendo, don Óscar. Parece que dos pedidos quedaron contados dos veces al reprogramarlos. Le confirmo hoy mismo.'],
            ],
        ],
        [
            478, 'Quiero agregar dos operarios más', TemaDeTicket::Otro, EstadoDeTicket::Abierto,
            PrioridadDeTicket::Baja, CanalDeTicket::Hilo, 'elena@bordadosxela.gt', null, 26 * 60,
            [
                [OrigenDeMensaje::Taller, 0, 'Estoy en la prueba de 30 días. ¿Puedo invitar a dos operarios más o eso ya es del plan de pago?'],
            ],
        ],
        [
            476, 'Consulta sobre el punto de reorden del inventario', TemaDeTicket::Otro, EstadoDeTicket::Resuelto,
            PrioridadDeTicket::Baja, CanalDeTicket::Hilo, 'elena@bordadosxela.gt', 'carlos@crokis.com', 47 * 60,
            [
                [OrigenDeMensaje::Taller, 0, '¿El punto de reorden lo pongo en conos o en metros de hilo?'],
                [OrigenDeMensaje::Crokis, 25, 'En la unidad con la que compra, doña Elena. Si compra por conos, en conos. Así la alerta le llega cuando le queden los conos que puso.'],
                [OrigenDeMensaje::Taller, 46, 'Clarísimo, gracias.'],
            ],
        ],
        [
            475, 'No me llegó el enlace para activar la cuenta', TemaDeTicket::Otro, EstadoDeTicket::Abierto,
            PrioridadDeTicket::Alta, CanalDeTicket::Correo, 'karla@textilesmixco.gt', 'julio@crokis.com', 49 * 60,
            [
                [OrigenDeMensaje::Taller, 0, 'Buenas tardes, me dijeron que me llegaría un correo para entrar al sistema pero no aparece nada, ni en spam.'],
            ],
        ],
        [
            474, 'Error al guardar escalas de precio', TemaDeTicket::Catalogo, EstadoDeTicket::Resuelto,
            PrioridadDeTicket::Media, CanalDeTicket::Hilo, 'rosa@serigrafiaelquetzal.gt', 'carlos@crokis.com', 74 * 60,
            [
                [OrigenDeMensaje::Taller, 0, 'Al poner la última escala sin tope no me guarda el servicio.'],
                [OrigenDeMensaje::Crokis, 75, 'Ya quedó corregido, Rosa. La última escala ahora se puede dejar sin tope y guarda bien.'],
            ],
        ],
        [
            473, 'Pregunta por la factura de la suscripción', TemaDeTicket::Cobros, EstadoDeTicket::Resuelto,
            PrioridadDeTicket::Baja, CanalDeTicket::Correo, 'paolo@monobranding.gt', 'ana@crokis.com', 4 * 24 * 60,
            [
                [OrigenDeMensaje::Taller, 0, '¿La factura de Crokis Pro me la pueden emitir a nombre de la empresa con NIT?'],
                [OrigenDeMensaje::Crokis, 25, 'Sí. En Configuración → Plan y facturación puede poner los datos fiscales y las próximas facturas ya salen con ese NIT.'],
            ],
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El DemoSoporteSeeder no se ejecuta en producción.');
        }

        // Los tickets cuelgan de la base de DemoSeeder: sin «Mono Branding» y sin Paolo no hay nada que sembrar.
        if (! Taller::query()->where('nombre', self::TALLER_BASE)->exists() || ! Usuario::query()->where('correo', self::AUTOR_BASE)->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $talleres = collect(self::TALLERES)->map(fn (array $datos, string $nombre): Taller => $this->taller($nombre, $datos));
            $autores = collect(self::PERSONAS)->map(fn (array $datos, string $correo): Usuario => $this->autor($correo, $datos, $talleres));

            foreach (self::TICKETS as $ticket) {
                $this->ticket($ticket, $talleres, $autores);
            }
        });
    }

    /**
     * @param  array{departamento: string|null, zona: string|null, plan: string, ciclo: string}  $datos
     */
    private function taller(string $nombre, array $datos): Taller
    {
        $taller = Taller::query()->where('nombre', $nombre)->first();

        if ($taller !== null) {
            return $taller;
        }

        $taller = new Taller(['nombre' => $nombre, 'departamento' => $datos['departamento'], 'municipio_zona' => $datos['zona']]);
        $taller->forceFill(['estado' => EstadoTaller::Activo, 'onboarding_completado_at' => now()])->save();

        $plan = Plan::query()->where('clave', $datos['plan'])->first();

        if ($plan === null) {
            return $taller;
        }

        $prueba = $datos['ciclo'] === 'prueba';

        Suscripcion::query()->create([
            'taller_id' => $taller->getKey(),
            'plan_id' => $plan->getKey(),
            'ciclo' => $datos['ciclo'],
            'estado' => $prueba ? EstadoSuscripcion::Prueba : EstadoSuscripcion::AlDia,
            'monto_centavos' => $datos['ciclo'] === 'mensual' ? $plan->precio_mensual_centavos : 0,
            'inicia_el' => now()->subDays($prueba ? 10 : 90),
            'proximo_cobro_el' => $datos['ciclo'] === 'mensual' ? now()->startOfMonth()->addMonth() : null,
            'prueba_termina_el' => $prueba ? now()->addDays(20) : null,
        ]);

        return $taller;
    }

    /**
     * @param  array{0: string, 1: string, 2: ClaveRol, 3: EstadoMembresia}  $datos
     * @param  Collection<string, Taller>  $talleres
     */
    private function autor(string $correo, array $datos, Collection $talleres): Usuario
    {
        [$nombre, $nombreDelTaller, $rol, $estado] = $datos;
        $taller = $talleres[$nombreDelTaller];

        $usuario = Usuario::query()->where('correo', $correo)->first();

        if ($usuario === null) {
            $activo = $estado !== EstadoMembresia::Pendiente;

            $usuario = new Usuario(['nombre' => $nombre, 'correo' => $correo]);
            $usuario->forceFill([
                'tipo' => TipoUsuario::Taller,
                'estado' => $activo ? EstadoUsuario::Activo : EstadoUsuario::Pendiente,
                'password' => $activo ? DemoSeeder::PASSWORD : null,
                'activado_at' => $activo ? now() : null,
            ])->save();
        }

        $esDueno = $rol === ClaveRol::Dueno;

        Membresia::query()->firstOrCreate(
            ['usuario_id' => $usuario->getKey(), 'taller_id' => $taller->getKey()],
            [
                'rol_id' => Rol::porClave($rol)->getKey(),
                'estado' => $estado,
                // Un solo dueño principal por taller: solo si todavía no tiene uno.
                'es_principal' => $esDueno && ! $taller->membresias()->where('es_principal', true)->exists(),
                'aceptada_at' => $estado === EstadoMembresia::Pendiente ? null : now(),
            ],
        );

        return $usuario;
    }

    /**
     * @param  array{0: int, 1: string, 2: TemaDeTicket, 3: EstadoDeTicket, 4: PrioridadDeTicket, 5: CanalDeTicket, 6: string, 7: string|null, 8: int, 9: list<array{0: OrigenDeMensaje, 1: int, 2: string}>}  $fila
     * @param  Collection<string, Taller>  $talleres
     * @param  Collection<string, Usuario>  $autores
     */
    private function ticket(array $fila, Collection $talleres, Collection $autores): void
    {
        [$numero, $asunto, $tema, $estado, $prioridad, $canal, $correoDelAutor, $atiende, $minutosAtras, $hilo] = $fila;

        if (Ticket::query()->where('numero', $numero)->exists()) {
            return;
        }

        $autor = $autores[$correoDelAutor];
        $tallerId = $talleres[self::PERSONAS[$correoDelAutor][1]]->getKey();
        $agenteId = $atiende === null ? null : Usuario::query()->where('correo', $atiende)->value('id');

        $inicio = Carbon::now()->subMinutes($minutosAtras);
        $respuesta = collect($hilo)->first(fn (array $mensaje): bool => $mensaje[0] === OrigenDeMensaje::Crokis);
        $respondidoEn = $respuesta === null ? null : $inicio->copy()->addMinutes($respuesta[1]);
        $ultimoEn = $inicio->copy()->addMinutes((int) collect($hilo)->max(fn (array $mensaje): int => $mensaje[1]));

        // El número lo asigna una secuencia que arranca en 1001: acá se fija el del prototipo.
        $ticket = (new Ticket)->forceFill([
            'numero' => $numero,
            'taller_id' => $tallerId,
            'autor_id' => $autor->getKey(),
            'asunto' => $asunto,
            'tema' => $tema,
            'pantalla_origen' => 'ayuda',
            'estado' => $estado,
            'prioridad' => $prioridad,
            'canal' => $canal,
            'asignado_a_id' => $agenteId,
            'primera_respuesta_at' => $respondidoEn,
            'resuelto_at' => $estado === EstadoDeTicket::Resuelto ? $ultimoEn : null,
            'created_at' => $inicio,
            'updated_at' => $ultimoEn,
        ]);
        $ticket->save();

        foreach ($hilo as [$origen, $minutos, $texto]) {
            (new MensajeTicket)->forceFill([
                'taller_id' => $tallerId,
                'ticket_id' => $ticket->getKey(),
                'origen' => $origen,
                'autor_id' => $origen === OrigenDeMensaje::Taller ? $autor->getKey() : $agenteId,
                'texto' => $texto,
                'created_at' => $inicio->copy()->addMinutes($minutos),
            ])->save();
        }
    }
}
