<?php

namespace Database\Seeders\VisonDigital;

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
}
