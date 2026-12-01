<?php

namespace App\Services\Acceso;

use App\Models\Seguridad\Usuario;

/**
 * Qué pasó con un intento de ingreso. Nunca distingue «el correo no existe»
 * de «la contraseña es incorrecta».
 */
final readonly class ResultadoIngreso
{
    public const COMPLETADO = 'completado';

    public const REQUIERE_CODIGO = 'requiere_codigo';

    public const CREDENCIALES_INVALIDAS = 'credenciales_invalidas';

    public const BLOQUEADO = 'bloqueado';

    public const CODIGO_INVALIDO = 'codigo_invalido';

    public const INGRESO_VENCIDO = 'ingreso_vencido';

    private function __construct(
        public string $estado,
        public ?Usuario $usuario = null,
        public int $segundosDeEspera = 0,
    ) {}

    public static function completado(Usuario $usuario): self
    {
        return new self(self::COMPLETADO, $usuario);
    }

    public static function requiereCodigo(Usuario $usuario): self
    {
        return new self(self::REQUIERE_CODIGO, $usuario);
    }

    public static function credencialesInvalidas(): self
    {
        return new self(self::CREDENCIALES_INVALIDAS);
    }

    public static function bloqueado(int $segundos): self
    {
        return new self(self::BLOQUEADO, segundosDeEspera: $segundos);
    }

    public static function codigoInvalido(): self
    {
        return new self(self::CODIGO_INVALIDO);
    }

    public static function ingresoVencido(): self
    {
        return new self(self::INGRESO_VENCIDO);
    }

    public function es(string $estado): bool
    {
        return $this->estado === $estado;
    }
}
