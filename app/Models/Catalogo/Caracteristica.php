<?php

namespace App\Models\Catalogo;

use Illuminate\Database\Eloquent\Model;

/**
 * Característica que una categoría pide definir en cada trabajo (tintas,
 * ubicación del arte, hilos, papel…). Lista global, igual para todos los talleres.
 *
 * @property int $id
 * @property string $clave
 * @property string $etiqueta
 * @property string|null $ejemplo
 * @property int $orden
 */
class Caracteristica extends Model
{
    protected $table = 'catalogo.caracteristicas';

    /**
     * Ejemplo que sugiere cada campo cuando la fila no trae uno propio.
     *
     * @var array<string, string>
     */
    public const EJEMPLOS = [
        'tintas' => 'Hasta 4 tintas',
        'ubicacion' => 'Pecho izquierdo',
        'hilos' => 'Hasta 12 hilos',
        'posicion' => 'Frente',
        'puntadas' => '6,500',
        'tamano' => '25 × 30 cm',
        'area' => '20 × 8 cm',
        'ancho' => '60 cm',
        'color_base' => 'Blanco',
        'vinil' => 'Blanco reflectivo',
        'nombres' => '25 nombres',
        'medida' => '35 × 40 cm',
        'material' => 'Acrílico 3 mm',
        'profundidad' => '0.5 mm',
        'acabado' => 'Mate',
        'papel' => 'Couché 150 g',
        'caras' => 'Tiro y retiro',
    ];

    /** @var list<string> */
    protected $fillable = ['clave', 'etiqueta', 'ejemplo', 'orden'];

    /**
     * Texto de ejemplo del campo en el formulario del servicio.
     */
    public function ejemploParaCampo(): string
    {
        return $this->ejemplo ?? self::EJEMPLOS[$this->clave] ?? '';
    }
}
