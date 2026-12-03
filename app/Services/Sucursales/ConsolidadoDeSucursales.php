<?php

namespace App\Services\Sucursales;

use App\Enums\RangoDeReporte;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Services\Produccion\CalendarioSemana;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Junta las cifras de todas las sucursales de una persona: ventas, pedidos,
 * cobros, stock y capacidad de cada una y el total del grupo. Solo lee.
 *
 * Cada sucursal se lee con `LectorDeSucursal` DENTRO de su propio ámbito
 * (`ContextoTaller::comoTaller`) y con la membresía que la persona tiene ahí:
 * jamás hay una consulta que cruce talleres, y lo que el rol de esa sucursal
 * no deja ver no se lee ni se suma. Solo entran las sucursales donde la
 * persona tiene una membresía activa. Una pausada (taller suspendido) no se
 * lee; una que falla se anota con `report()` y su fila avisa, sin tumbar las demás.
 */
class ConsolidadoDeSucursales
{
    public function __construct(
        private readonly ContextoTaller $contexto,
        private readonly SucursalesDeLaPersona $sucursales,
        private readonly LectorDeSucursal $lector,
    ) {}

    public function para(Usuario $usuario, RangoDeReporte $rango): Consolidado
    {
        $filas = $this->sucursales->membresias($usuario)
            ->map(fn (Membresia $membresia): FilaDeSucursal => $this->fila($membresia, $usuario, $rango))
            ->all();

        usort($filas, self::porVentas(...));

        return new Consolidado(
            rango: $rango,
            periodo: $rango->periodo(CalendarioSemana::hoyDe($this->tallerDeReferencia())),
            sucursales: $filas,
            totales: TotalesDelGrupo::de($filas),
            parcial: array_filter($filas, static fn (FilaDeSucursal $fila): bool => $fila->cifras === null || $fila->cifras->ocultaAlgo) !== [],
        );
    }

    private function fila(Membresia $membresia, Usuario $usuario, RangoDeReporte $rango): FilaDeSucursal
    {
        $taller = $membresia->taller;
        $fila = fn (EstadoDeSucursal $estado, ?CifrasDeSucursal $cifras = null): FilaDeSucursal => new FilaDeSucursal(
            uuid: $taller->uuid,
            nombre: $taller->nombre,
            zona: self::zona($taller->municipio_zona, $taller->departamento),
            iniciales: $taller->iniciales(),
            rol: $membresia->rol->nombreCorto(),
            actual: $taller->getKey() === $this->contexto->tallerId(),
            estado: $estado,
            cifras: $cifras,
        );

        if ($taller->estaSuspendido()) {
            return $fila(EstadoDeSucursal::Pausada);
        }

        try {
            $cifras = $this->contexto->comoTaller(
                $taller,
                fn (): CifrasDeSucursal => $this->lector->leer($taller, $usuario, $rango),
                $membresia,
            );
        } catch (Throwable $error) {
            report($error);

            return $fila(EstadoDeSucursal::ConError);
        }

        return $fila(EstadoDeSucursal::Normal, $cifras);
    }

    /**
     * Primero las que muestran ventas, de más a menos; después las que no (sin permiso, con
     * error), por nombre; al final las pausadas.
     */
    private static function porVentas(FilaDeSucursal $a, FilaDeSucursal $b): int
    {
        return [self::grupo($a), -($a->cifras?->ventasCentavos ?? 0), self::clave($a->nombre)]
            <=> [self::grupo($b), -($b->cifras?->ventasCentavos ?? 0), self::clave($b->nombre)];
    }

    private static function grupo(FilaDeSucursal $fila): int
    {
        return match (true) {
            $fila->estado === EstadoDeSucursal::Pausada => 2,
            $fila->conVentas() => 0,
            default => 1,
        };
    }

    private static function clave(string $nombre): string
    {
        return Str::lower(Str::ascii($nombre));
    }

    /**
     * «Zona 10 · Guatemala»; nulo si el taller no dice dónde está.
     */
    private static function zona(?string $zona, ?string $departamento): ?string
    {
        $partes = array_values(array_unique(array_filter([$zona, $departamento])));

        return $partes === [] ? null : implode(' · ', $partes);
    }

    /**
     * El taller con el que trabaja la persona ahora: de él sale la fecha de «hoy» del encabezado.
     */
    private function tallerDeReferencia(): Taller
    {
        return $this->contexto->taller() ?? throw new LogicException('«Sucursales» se arma desde una sucursal: falta el taller en el contexto.');
    }
}
