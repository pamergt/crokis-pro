<?php

namespace App\Services\Plataforma\Planes;

/**
 * Lo que dejó una corrida de `crokis:renovar-suscripciones` (o, dentro de ella,
 * el repaso de un taller): cuántas facturas generó, a cuántas pruebas les puso
 * fin, cuántas renovaciones no tuvieron costo, cuántos avisos dejó y cuántos
 * talleres no se pudieron revisar.
 */
final readonly class ResumenDeRenovacion
{
    /**
     * @param  list<string>  $talleresFacturados  nombres de los talleres con una factura nueva pendiente de pago
     */
    public function __construct(
        public int $talleres = 0,
        public int $facturas = 0,
        public int $pruebasTerminadas = 0,
        public int $sinCobro = 0,
        public int $avisosPrevios = 0,
        public int $avisosDeMora = 0,
        public int $omitidas = 0,
        public int $fallidos = 0,
        public array $talleresFacturados = [],
    ) {}

    public function sumar(self $otro): self
    {
        return new self(
            talleres: $this->talleres + $otro->talleres,
            facturas: $this->facturas + $otro->facturas,
            pruebasTerminadas: $this->pruebasTerminadas + $otro->pruebasTerminadas,
            sinCobro: $this->sinCobro + $otro->sinCobro,
            avisosPrevios: $this->avisosPrevios + $otro->avisosPrevios,
            avisosDeMora: $this->avisosDeMora + $otro->avisosDeMora,
            omitidas: $this->omitidas + $otro->omitidas,
            fallidos: $this->fallidos + $otro->fallidos,
            talleresFacturados: [...$this->talleresFacturados, ...$otro->talleresFacturados],
        );
    }
}
