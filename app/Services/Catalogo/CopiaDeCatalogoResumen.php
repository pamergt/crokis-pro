<?php

namespace App\Services\Catalogo;

/**
 * Cuánto trae la sucursal de origen y cuánto de eso se copia: lo que muestra la
 * vista previa y lo que se avisa al terminar. Las dos salen del mismo plan, así
 * que la vista previa dice exactamente lo que la copia va a hacer.
 */
final readonly class CopiaDeCatalogoResumen
{
    /**
     * @param  string  $origen  nombre de la sucursal de origen
     * @param  int  $categorias  las que tiene el origen
     * @param  int  $servicios  los que tiene el origen
     * @param  int  $categoriasNuevas  las que no existen aquí por nombre y se crean
     * @param  int  $serviciosNuevos  los que no existen aquí (por nombre, dentro de su categoría) y se crean
     * @param  int  $serviciosSaltados  los que ya existen y no se tocan
     */
    public function __construct(
        public string $origen,
        public int $categorias,
        public int $servicios,
        public int $categoriasNuevas,
        public int $serviciosNuevos,
        public int $serviciosSaltados,
    ) {}

    /**
     * Categorías del origen que ya existen aquí por nombre (no se crean ni se cambian).
     */
    public function categoriasSaltadas(): int
    {
        return $this->categorias - $this->categoriasNuevas;
    }

    /**
     * El origen no tiene catálogo.
     */
    public function estaVacio(): bool
    {
        return $this->categorias === 0 && $this->servicios === 0;
    }

    /**
     * El origen tiene catálogo, pero todo ya existe aquí.
     */
    public function nadaQueCopiar(): bool
    {
        return $this->categoriasNuevas === 0 && $this->serviciosNuevos === 0;
    }

    /**
     * «12 servicios en 5 categorías».
     */
    public function titular(): string
    {
        if ($this->servicios === 0) {
            return self::cantidad($this->categorias, 'categoría', 'categorías').' sin servicios';
        }

        return self::cantidad($this->servicios, 'servicio', 'servicios').' en '.self::cantidad($this->categorias, 'categoría', 'categorías');
    }

    /**
     * «Vas a copiar 8 servicios y 2 categorías nuevas.»
     */
    public function detalle(): string
    {
        return 'Vas a copiar '.$this->loNuevo().'.';
    }

    /**
     * Lo que ya existe aquí y se salta, una frase por cosa; vacío si no se salta nada.
     *
     * @return list<string>
     */
    public function saltos(): array
    {
        $frases = [];

        if ($this->serviciosSaltados > 0) {
            $frases[] = self::cantidad($this->serviciosSaltados, 'servicio ya existe', 'servicios ya existen').' aquí por nombre y '.($this->serviciosSaltados === 1 ? 'se salta' : 'se saltan').'.';
        }

        if ($this->categoriasSaltadas() > 0) {
            $frases[] = self::cantidad($this->categoriasSaltadas(), 'categoría ya existe', 'categorías ya existen').' aquí y no '.($this->categoriasSaltadas() === 1 ? 'se toca' : 'se tocan').'.';
        }

        return $frases;
    }

    /**
     * El aviso de éxito: «Copiaste 8 servicios de Visión Digital · Zona 10. Se crearon 2 categorías nuevas.»
     */
    public function aviso(): string
    {
        if ($this->nadaQueCopiar()) {
            return "No copiaste nada: lo de {$this->origen} ya estaba aquí.";
        }

        if ($this->serviciosNuevos === 0) {
            return 'Copiaste '.self::cantidad($this->categoriasNuevas, 'categoría', 'categorías')." de {$this->origen}.";
        }

        $aviso = 'Copiaste '.self::cantidad($this->serviciosNuevos, 'servicio', 'servicios')." de {$this->origen}.";

        if ($this->categoriasNuevas > 0) {
            $aviso .= ' '.($this->categoriasNuevas === 1 ? 'Se creó 1 categoría nueva.' : "Se crearon {$this->categoriasNuevas} categorías nuevas.");
        }

        return $aviso;
    }

    /**
     * Lo que queda anotado en la bitácora: «Creó 8 servicios y 2 categorías nuevas. Saltó 4 servicios que ya existían.»
     */
    public function constancia(): string
    {
        $texto = 'Creó '.$this->loNuevo().'.';

        if ($this->serviciosSaltados > 0) {
            $texto .= ' Saltó '.self::cantidad($this->serviciosSaltados, 'servicio que ya existía', 'servicios que ya existían').'.';
        }

        return $texto;
    }

    /**
     * «8 servicios y 2 categorías nuevas», solo con lo que no es cero.
     */
    private function loNuevo(): string
    {
        $partes = [];

        if ($this->serviciosNuevos > 0) {
            $partes[] = self::cantidad($this->serviciosNuevos, 'servicio', 'servicios');
        }

        if ($this->categoriasNuevas > 0) {
            $partes[] = self::cantidad($this->categoriasNuevas, 'categoría nueva', 'categorías nuevas');
        }

        return implode(' y ', $partes);
    }

    private static function cantidad(int $cuantos, string $uno, string $varios): string
    {
        return $cuantos === 1 ? "1 {$uno}" : "{$cuantos} {$varios}";
    }
}
