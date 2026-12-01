<?php

namespace App\Console\Commands;

use App\Enums\ClaveRol;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Rules\PasswordSegura;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

use function Laravel\Prompts\password;

/**
 * Crea el primer Super-admin de una instalación. No hay registro abierto:
 * a partir de esta cuenta, el resto del equipo se invita desde el panel.
 */
class CrearAdministrador extends Command
{
    protected $signature = 'crokis:crear-admin {nombre : Nombre completo} {correo : Correo con el que va a entrar}';

    protected $description = 'Crea una cuenta de Super-admin del panel de Crokis';

    public function handle(): int
    {
        $datos = [
            'nombre' => (string) $this->argument('nombre'),
            'correo' => mb_strtolower(trim((string) $this->argument('correo'))),
            // La contraseña se pide por teclado: nunca queda en el historial de la terminal.
            'password' => password('Contraseña (mínimo 8 caracteres, una mayúscula y un número)', required: true),
        ];

        $validador = Validator::make($datos, [
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'correo' => ['required', 'email:rfc', 'max:190', Rule::unique(Usuario::class, 'correo')],
            'password' => ['required', new PasswordSegura],
        ]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $usuario = new Usuario(['nombre' => $datos['nombre'], 'correo' => $datos['correo']]);

        $usuario->forceFill([
            'tipo' => TipoUsuario::Interno,
            'estado' => EstadoUsuario::Activo,
            'rol_interno_id' => Rol::porClave(ClaveRol::SuperAdmin)->getKey(),
            'password' => $datos['password'],
            'activado_at' => now(),
            'password_cambiada_at' => now(),
        ])->save();

        $this->components->info("Super-admin creado: {$usuario->correo}. En su primer ingreso se le pedirá el código por correo.");

        return self::SUCCESS;
    }
}
