<?php

namespace App\Services\Plataforma\Planes;

use App\Models\Plataforma\Factura;
use App\Models\Plataforma\Taller;
use App\Services\Plataforma\Configuracion\Ajustes;

/**
 * Lo que dice la factura imprimible de la suscripción de un taller: número,
 * estado, periodo, concepto, el desglose del monto, quién emite y a quién se
 * emite. Solo lleva lo que existe: el emisor sale de los ajustes de la
 * plataforma y el receptor, del perfil del taller; un dato que falta no se inventa.
 */
final class DocumentoDeFactura
{
    private const FORMATO_DE_FECHA = 'D [de] MMMM [de] YYYY';

    public function __construct(private readonly Ajustes $ajustes) {}

    /**
     * @return array{
     *     numero: string,
     *     estado: string,
     *     etiqueta: string,
     *     fecha: string,
     *     pagadaEl: string|null,
     *     periodo: string|null,
     *     concepto: string,
     *     lineas: list<array{etiqueta: string, valor: string, fuerte: bool}>,
     *     emisor: array{nombre: string, datos: list<string>},
     *     receptor: array{nombre: string, nit: string|null, datos: list<string>}
     * }
     */
    public function de(Factura $factura, Taller $taller): array
    {
        return [
            'numero' => $factura->numeroImpreso(),
            'estado' => $factura->estado,
            'etiqueta' => Factura::ESTADOS[$factura->estado] ?? $factura->estado,
            'fecha' => $factura->fecha->isoFormat(self::FORMATO_DE_FECHA),
            'pagadaEl' => $factura->pagada_at?->timezone($taller->zona_horaria)->isoFormat(self::FORMATO_DE_FECHA),
            'periodo' => $this->periodo($factura),
            'concepto' => $factura->concepto,
            'lineas' => $this->lineas($factura),
            'emisor' => $this->emisor(),
            'receptor' => $this->receptor($factura, $taller),
        ];
    }

    private function periodo(Factura $factura): ?string
    {
        if ($factura->periodo_inicia_el === null) {
            return null;
        }

        $desde = $factura->periodo_inicia_el->isoFormat(self::FORMATO_DE_FECHA);

        return $factura->periodo_termina_el === null
            ? "Desde el {$desde}"
            : "Del {$desde} al ".$factura->periodo_termina_el->isoFormat(self::FORMATO_DE_FECHA);
    }

    /**
     * El desglose del monto: precio de lista y descuento del cupón (si hubo), subtotal, IVA y total.
     *
     * @return list<array{etiqueta: string, valor: string, fuerte: bool}>
     */
    private function lineas(Factura $factura): array
    {
        $dinero = static fn (int $centavos): string => Quetzales::formato($centavos, compacto: false);
        $lineas = [];

        if ($factura->descuento_centavos > 0) {
            $lineas[] = ['etiqueta' => 'Precio de lista', 'valor' => $dinero($factura->subtotal_centavos + $factura->descuento_centavos), 'fuerte' => false];
            $lineas[] = [
                'etiqueta' => $factura->cupon_codigo !== null ? "Descuento del cupón {$factura->cupon_codigo}" : 'Descuento',
                'valor' => '− '.$dinero($factura->descuento_centavos),
                'fuerte' => false,
            ];
        }

        $lineas[] = ['etiqueta' => 'Subtotal', 'valor' => $dinero($factura->subtotal_centavos), 'fuerte' => false];
        $lineas[] = ['etiqueta' => 'IVA '.PrimerCobro::IVA_PORCENTAJE.' %', 'valor' => $dinero($factura->iva_centavos), 'fuerte' => false];
        $lineas[] = ['etiqueta' => 'Total', 'valor' => $dinero($factura->total_centavos), 'fuerte' => true];

        return $lineas;
    }

    /**
     * @return array{nombre: string, datos: list<string>}
     */
    private function emisor(): array
    {
        $telefono = $this->ajustes->get(Ajustes::TELEFONO_SOPORTE);

        return [
            'nombre' => (string) $this->ajustes->get(Ajustes::NOMBRE_PLATAFORMA, config('app.name')),
            'datos' => $this->presentes([
                $this->ajustes->get(Ajustes::CORREO_GENERAL, $this->ajustes->get(Ajustes::CORREO_SOPORTE)),
                $telefono === null ? null : "Tel. {$telefono}",
            ]),
        ];
    }

    /**
     * @return array{nombre: string, nit: string|null, datos: list<string>}
     */
    private function receptor(Factura $factura, Taller $taller): array
    {
        $nit = $factura->nit ?? $taller->nit;

        return [
            'nombre' => $taller->nombre,
            'nit' => filled($nit) ? (string) $nit : null,
            'datos' => $this->presentes([
                $taller->direccion,
                implode(', ', array_filter([$taller->municipio_zona, $taller->departamento], filled(...))),
                $taller->correo,
                filled($taller->telefono) ? "Tel. {$taller->telefono}" : null,
            ]),
        ];
    }

    /**
     * @param  list<mixed>  $valores
     * @return list<string>
     */
    private function presentes(array $valores): array
    {
        return array_values(array_map('strval', array_filter($valores, filled(...))));
    }
}
