<?php

namespace App\Enums;

/**
 * Los tipos con que Configuración → Auditoría agrupa la bitácora. La bitácora
 * guarda un `evento` (`taller.creado`); cada tipo reúne los eventos que el
 * equipo de Crokis lee como una misma clase de acción. Todo evento que no
 * está en ninguna lista es «Otros».
 *
 * | Tipo               | Eventos                                          |
 * |--------------------|--------------------------------------------------|
 * | Taller creado      | `taller.creado`                                  |
 * | Suspensión         | `taller.suspendido`, `taller.reactivado`         |
 * | Entró como taller  | `impersonacion.*` (al entrar y al salir)         |
 * | Cambio de plan     | `taller.plan_cambiado`                           |
 * | Usuario interno    | `interno.*`                                      |
 * | Otros              | todo lo demás (`configuracion.*`, `pedido.*`, …) |
 */
enum TipoDeAuditoria: string
{
    case Taller = 'taller';
    case Suspension = 'suspension';
    case Impersonar = 'impersonar';
    case Plan = 'plan';
    case Interno = 'interno';
    case Otros = 'otros';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Taller => 'Taller creado',
            self::Suspension => 'Suspensión',
            self::Impersonar => 'Entró como taller',
            self::Plan => 'Cambio de plan',
            self::Interno => 'Usuario interno',
            self::Otros => 'Otros',
        };
    }

    /** Nombre del ícono en `config/iconos.php`. */
    public function icono(): string
    {
        return match ($this) {
            self::Taller => 'talleres',
            self::Suspension => 'pausa',
            self::Impersonar => 'ojo',
            self::Plan => 'planes',
            self::Interno => 'internos',
            self::Otros => 'registro',
        };
    }

    /**
     * @return array{bg: string, fg: string, punto: string}
     */
    public function colores(): array
    {
        return match ($this) {
            self::Taller => ['bg' => '#E4F1F2', 'fg' => '#0E7480', 'punto' => '#0E7480'],
            self::Suspension => ['bg' => '#FFF0EC', 'fg' => '#C4462A', 'punto' => '#FF5A3C'],
            self::Impersonar => ['bg' => '#F4F8F8', 'fg' => '#3F5B60', 'punto' => '#667A7E'],
            self::Plan => ['bg' => '#FEF7EA', 'fg' => '#A5690A', 'punto' => '#F3A712'],
            self::Interno => ['bg' => '#EEF9F3', 'fg' => '#2E9E6B', 'punto' => '#2E9E6B'],
            self::Otros => ['bg' => '#F4F8F8', 'fg' => '#3F5B60', 'punto' => '#8FA3A6'],
        };
    }

    /** Clase de fondo de la fila: la suspensión se tiñe de coral tenue para que se note. */
    public function fondoDeFila(): string
    {
        return $this === self::Suspension ? 'bg-[#FFFAF8]' : 'bg-white';
    }

    /**
     * Eventos exactos del tipo.
     *
     * @return list<string>
     */
    public function eventos(): array
    {
        return match ($this) {
            self::Taller => ['taller.creado'],
            self::Suspension => ['taller.suspendido', 'taller.reactivado'],
            self::Plan => ['taller.plan_cambiado'],
            self::Impersonar, self::Interno, self::Otros => [],
        };
    }

    /**
     * Prefijos de evento del tipo (`interno.` reúne `interno.invitado`, `interno.rol_cambiado`…).
     *
     * @return list<string>
     */
    public function prefijos(): array
    {
        return match ($this) {
            self::Impersonar => ['impersonacion.'],
            self::Interno => ['interno.'],
            self::Taller, self::Suspension, self::Plan, self::Otros => [],
        };
    }

    /**
     * Los cinco tipos del diseño: todos menos «Otros».
     *
     * @return list<self>
     */
    public static function conocidos(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $tipo): bool => $tipo !== self::Otros));
    }

    public static function desde(string $evento): self
    {
        foreach (self::conocidos() as $tipo) {
            if (in_array($evento, $tipo->eventos(), true)) {
                return $tipo;
            }

            foreach ($tipo->prefijos() as $prefijo) {
                if (str_starts_with($evento, $prefijo)) {
                    return $tipo;
                }
            }
        }

        return self::Otros;
    }
}
