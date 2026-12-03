<?php

namespace Database\Seeders\VisonDigital;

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
 * Las personas de Visón Digital y su rol en cada sucursal. Una persona es una
 * sola cuenta con una membresía por sucursal: Dirección General es Dueña de
 * las cuatro, la gerencia regional es Gerente de tres y una persona de Ventas
 * trabaja en dos.
 *
 * Los nombres y correos son inventados (`@visondigital.demo`) y todas las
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
        ['direccion', 'Ricardo Monzón', ['zona10' => 'dueno', 'mixco' => 'dueno', 'villanueva' => 'dueno', 'xela' => 'dueno'], 95],
        ['regional', 'Karla Velásquez', ['zona10' => 'gerente', 'mixco' => 'gerente', 'villanueva' => 'gerente'], 40],
        ['gerencia.zona10', 'Andrea Lemus', ['zona10' => 'gerente'], 25],
        ['ventas1.zona10', 'Diego Orellana', ['zona10' => 'ventas', 'mixco' => 'ventas'], 180],
        ['ventas2.zona10', 'Brenda Tzul', ['zona10' => 'ventas'], 1_500],
        ['operario1.zona10', 'Mario Chacón', ['zona10' => 'operario'], 60],
        ['operario2.zona10', 'Jonatán Ixcoy', ['zona10' => 'operario'], 2_900],
        ['gerencia.mixco', 'Héctor Barrios', ['mixco' => 'gerente'], 70],
        ['ventas1.mixco', 'Evelyn Choc', ['mixco' => 'ventas'], 300],
        ['ventas2.mixco', 'Wilmer Sagastume', ['mixco' => 'ventas'], 1_700],
        ['operario1.mixco', 'Edgar Cabrera', ['mixco' => 'operario'], 130],
        ['operario2.mixco', 'Rosa Ajú', ['mixco' => 'operario'], 4_300],
        ['gerencia.villanueva', 'Silvia Montenegro', ['villanueva' => 'gerente'], 15],
        ['ventas1.villanueva', 'Oswaldo Paz', ['villanueva' => 'ventas'], 200],
        ['ventas2.villanueva', 'Karen Quiñónez', ['villanueva' => 'ventas'], 1_200],
        ['operario1.villanueva', 'Rolando Tohom', ['villanueva' => 'operario'], 35],
        ['operario2.villanueva', 'Lesbia Morales', ['villanueva' => 'operario'], 2_500],
        ['gerencia.xela', 'Fredy Tacam', ['xela' => 'gerente'], 90],
        ['ventas1.xela', 'Alejandra Ixchop', ['xela' => 'ventas'], 400],
        ['ventas2.xela', 'Byron Sacor', ['xela' => 'ventas'], 2_200],
        ['operario1.xela', 'Efraín Cux', ['xela' => 'operario'], 160],
        ['operario2.xela', 'Marleny Batz', ['xela' => 'operario'], 5_800],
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
