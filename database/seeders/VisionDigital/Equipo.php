<?php

namespace Database\Seeders\VisionDigital;

use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Las personas de Visión Digital y su rol en cada sucursal. Una persona es una
 * sola cuenta con una membresía por sucursal: Dirección General es Dueña de
 * las cuatro (tres tiendas y la planta), la gerencia regional es Gerente de tres
 * (Cayalá, Las Majadas y la planta) y una persona de Ventas trabaja en dos tiendas.
 *
 * Los nombres y correos son inventados (`@visiondigital.demo`) y todas las
 * cuentas usan la contraseña de demostración. Nadie queda «pendiente» ni con
 * cambio de contraseña por hacer.
 */
final class Equipo
{
    /**
     * Correo (antes de la @), nombre, rol por sucursal y minutos desde su último acceso.
     *
     * @var list<array{0: string, 1: string, 2: array<string, string>, 3: int}>
     */
    private const PERSONAS = [
        ['direccion', 'Ricardo Monzón', ['cayala' => 'dueno', 'majadas' => 'dueno', 'vistahermosa' => 'dueno', 'planta' => 'dueno'], 95],
        ['regional', 'Karla Velásquez', ['cayala' => 'gerente', 'majadas' => 'gerente', 'planta' => 'gerente'], 40],
        ['gerencia.cayala', 'Héctor Barrios', ['cayala' => 'gerente'], 70],
        ['ventas1.cayala', 'Evelyn Choc', ['cayala' => 'ventas', 'majadas' => 'ventas'], 180],
        ['ventas2.cayala', 'Wilmer Sagastume', ['cayala' => 'ventas'], 1_700],
        ['operario1.cayala', 'Edgar Cabrera', ['cayala' => 'operario'], 130],
        ['operario2.cayala', 'Rosa Ajú', ['cayala' => 'operario'], 4_300],
        ['gerencia.majadas', 'Andrea Lemus', ['majadas' => 'gerente'], 25],
        ['ventas1.majadas', 'Diego Orellana', ['majadas' => 'ventas'], 300],
        ['ventas2.majadas', 'Brenda Tzul', ['majadas' => 'ventas'], 1_500],
        ['operario1.majadas', 'Mario Chacón', ['majadas' => 'operario'], 60],
        ['operario2.majadas', 'Jonatán Ixcoy', ['majadas' => 'operario'], 2_900],
        ['gerencia.vistahermosa', 'Fredy Tacam', ['vistahermosa' => 'gerente'], 90],
        ['ventas1.vistahermosa', 'Alejandra Ixchop', ['vistahermosa' => 'ventas'], 400],
        ['ventas2.vistahermosa', 'Byron Sacor', ['vistahermosa' => 'ventas'], 2_200],
        ['operario1.vistahermosa', 'Efraín Cux', ['vistahermosa' => 'operario'], 160],
        ['operario2.vistahermosa', 'Marleny Batz', ['vistahermosa' => 'operario'], 5_800],
        ['gerencia.planta', 'Silvia Montenegro', ['planta' => 'gerente'], 15],
        ['ventas1.planta', 'Oswaldo Paz', ['planta' => 'ventas'], 200],
        ['ventas2.planta', 'Karen Quiñónez', ['planta' => 'ventas'], 1_200],
        ['operario1.planta', 'Rolando Tohom', ['planta' => 'operario'], 35],
        ['operario2.planta', 'Lesbia Morales', ['planta' => 'operario'], 2_500],
    ];

    private const ROLES = [
        'dueno' => ClaveRol::Dueno,
        'gerente' => ClaveRol::Gerente,
        'ventas' => ClaveRol::Ventas,
        'operario' => ClaveRol::Operario,
    ];

    /** @var array<string, Usuario> correo → persona */
    private array $personas = [];

    public function __construct(
        private readonly string $dominio,
        private readonly CarbonImmutable $ahora,
        private readonly CarbonImmutable $desde,
    ) {}

    /** El correo completo de una persona del equipo. */
    public function correo(string $local): string
    {
        return "{$local}@{$this->dominio}";
    }

    /**
     * Crea las cuentas que no existan (se buscan por correo; las que ya están no se tocan).
     */
    public function crearCuentas(Azar $azar): void
    {
        $existentes = Usuario::withTrashed()
            ->whereIn('correo', array_map(fn (array $persona): string => $this->correo($persona[0]), self::PERSONAS))
            ->get()
            ->keyBy('correo');

        // Una sola vez: encriptar la contraseña es lo más lento de crear una cuenta.
        $contrasena = $existentes->count() < count(self::PERSONAS) ? Hash::make(DemoSeeder::PASSWORD) : null;

        foreach (self::PERSONAS as [$local, $nombre, , $minutos]) {
            $correo = $this->correo($local);

            if ($existentes->has($correo)) {
                $this->personas[$correo] = $existentes->get($correo);

                continue;
            }

            $usuario = new Usuario(['nombre' => $nombre, 'correo' => $correo, 'telefono' => $azar->telefono(celular: true)]);
            $usuario->forceFill([
                'tipo' => TipoUsuario::Taller,
                'estado' => EstadoUsuario::Activo,
                'password' => $contrasena,
                'activado_at' => $this->desde,
                'password_cambiada_at' => $this->desde,
                'ultimo_ingreso_at' => $this->ahora->subMinutes($minutos),
                'created_at' => $this->desde,
            ])->save();

            $this->personas[$correo] = $usuario;
        }
    }

    /**
     * Les da su membresía en la sucursal (la que ya tienen no se toca) y
     * devuelve quién es quién ahí.
     */
    public function vincular(Taller $taller, Sucursal $sucursal, Azar $azar): PersonalDeSucursal
    {
        $direccion = $this->persona('direccion');
        $existentes = Membresia::query()->where('taller_id', $taller->getKey())->pluck('usuario_id')->flip();

        $ventas = $operarios = $nombres = [];
        $gerente = $regional = null;

        foreach (self::PERSONAS as [$local, , $roles, $minutos]) {
            $rol = $roles[$sucursal->clave] ?? null;

            if ($rol === null) {
                continue;
            }

            $usuario = $this->persona($local);
            $nombres[$usuario->getKey()] = $usuario->nombre;

            if (! $existentes->has($usuario->getKey())) {
                $membresia = new Membresia([
                    'taller_id' => $taller->getKey(),
                    'usuario_id' => $usuario->getKey(),
                    'rol_id' => Rol::porClave(self::ROLES[$rol])->getKey(),
                    'estado' => EstadoMembresia::Activo,
                    // Dirección General es la dueña principal de las cuatro sucursales.
                    'es_principal' => $rol === 'dueno',
                    'invitado_por_id' => $usuario->is($direccion) ? null : $direccion->getKey(),
                    'aceptada_at' => $taller->created_at,
                ]);
                $membresia->forceFill([
                    'ultimo_acceso_at' => $this->ahora->subMinutes($minutos + $azar->entre(0, 600)),
                    'created_at' => $taller->created_at,
                ])->save();
            }

            match (true) {
                $rol === 'ventas' => $ventas[] = $usuario->getKey(),
                $rol === 'operario' => $operarios[] = $usuario->getKey(),
                $local === 'regional' => $regional = $usuario->getKey(),
                $rol === 'gerente' => $gerente = $usuario->getKey(),
                default => null,
            };
        }

        return new PersonalDeSucursal($direccion->getKey(), $gerente, $regional, $ventas, $operarios, $nombres);
    }

    private function persona(string $local): Usuario
    {
        return $this->personas[$this->correo($local)];
    }
}
