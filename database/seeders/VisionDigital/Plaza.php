<?php

namespace Database\Seeders\VisionDigital;

use App\Models\Plataforma\Taller;
use Carbon\CarbonImmutable;

/**
 * Lo que se va sabiendo de una sucursal mientras se siembra: su taller, el
 * «hoy» de Guatemala y lo que ya se creó (equipo, catálogo, máquinas, clientes).
 * Cada paso de la siembra lee lo que dejaron los anteriores.
 */
final class Plaza
{
    /** Persona del equipo → su id, por rol en esta sucursal. */
    public PersonalDeSucursal $personal;

    /** @var array<string, ServicioDelCatalogo> nombre → servicio */
    public array $servicios = [];

    /** @var list<MaquinaSembrada> */
    public array $maquinas = [];

    /** @var list<ClienteSembrado> */
    public array $clientes = [];

    /** @var list<PedidoSembrado> */
    public array $pedidos = [];

    /** @var array<string, int> clave de la técnica → id */
    public array $tecnicas = [];

    /** @var array<string, int> técnica → piezas de los pedidos entregados en las últimas cuatro semanas */
    public array $piezasPorTecnica = [];

    /** @var list<array{uuid: string, nombre: string, existencia: int, reorden: int, unidad: string}> */
    public array $insumosPorReponer = [];

    public function __construct(
        public readonly Sucursal $sucursal,
        public readonly Taller $taller,
        public readonly CarbonImmutable $ahora,
        public readonly Azar $azar,
    ) {}

    /** El día de hoy en el taller, a las 00:00. */
    public function hoy(): CarbonImmutable
    {
        return $this->ahora->startOfDay();
    }

    /** `$dias` días antes de hoy (negativos: después), a la hora indicada, sin pasar de ahora. */
    public function dia(int $dias, int $hora = 10, int $minuto = 0): CarbonImmutable
    {
        return $this->hoy()->subDays($dias)->setTime($hora, $minuto)->min($this->ahora);
    }

    /** Como `dia()`, pero si cae en domingo, cuando las sucursales cierran, va al sábado anterior. */
    public function diaLaboral(int $dias, int $hora = 10, int $minuto = 0): CarbonImmutable
    {
        $dia = $this->dia($dias, $hora, $minuto);

        return $dia->dayOfWeekIso === 7 ? $dia->subDay() : $dia;
    }

    /**
     * Un momento al azar dentro del horario de atención de la sucursal, `$dias` días antes de hoy
     * (si cae en domingo, al sábado anterior). Entre `$desde` y `$hasta` se acota la hora, sin salirse del horario.
     */
    public function momentoLaboral(int $dias, Azar $azar, int $desde = 0, int $hasta = 24): CarbonImmutable
    {
        $dia = $this->hoy()->subDays($dias);
        $dia = $dia->dayOfWeekIso === 7 ? $dia->subDay() : $dia;
        [$abre, $cierra] = $this->sucursal->horasDeAtencion($dia->dayOfWeekIso);
        $abre = max($abre, $desde);
        $cierra = min($cierra, $hasta);

        return $dia->setTime($azar->entre($abre, max($abre, $cierra - 1)), $azar->entre(0, 59))->min($this->ahora);
    }
}
