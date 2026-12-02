<?php

namespace App\Services\Plataforma\Planes;

use App\Services\Plataforma\Configuracion\Ajustes;

/**
 * Cómo se le paga a Crokis, tal como lo escribe el equipo en Configuración →
 * General → «Facturación y cobros». Es texto plano con saltos de línea: quien lo
 * muestra lo escapa (nunca como HTML) y respeta los saltos (`whitespace-pre-line`).
 * Sin instrucciones escritas, cada pantalla conserva su texto de siempre
 * («pedí los datos desde Ayuda»).
 */
final class InstruccionesDePago
{
    public function __construct(private readonly Ajustes $ajustes) {}

    /**
     * El texto de las instrucciones, o nulo si Crokis todavía no las escribió.
     */
    public function texto(): ?string
    {
        $texto = $this->ajustes->get(Ajustes::INSTRUCCIONES_DE_PAGO);
        $texto = is_string($texto) ? trim($texto) : '';

        return $texto === '' ? null : $texto;
    }

    /**
     * Las líneas con texto, sin espacios en los bordes ni líneas en blanco. Para el correo, que
     * arma un párrafo por línea (como las plantillas de Configuración → Correos).
     *
     * @return list<string>
     */
    public function lineas(): array
    {
        $texto = $this->texto();

        if ($texto === null) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), preg_split('/\R/u', $texto) ?: []),
            static fn (string $linea): bool => $linea !== '',
        ));
    }
}
