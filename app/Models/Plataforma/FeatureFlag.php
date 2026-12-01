<?php

namespace App\Models\Plataforma;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Función de la plataforma que el equipo de Crokis enciende o apaga. Encendida,
 * llega a los talleres que indica su alcance; apagada, a ninguno.
 * Para saber si una función está activa para un taller se usa
 * `App\Services\Plataforma\Configuracion\FeatureFlags::activa()`.
 *
 * @property int $id
 * @property string $clave
 * @property string $etiqueta
 * @property string|null $descripcion
 * @property bool $encendido
 * @property string $alcance todos | planes | talleres | nuevos | interno
 * @property string|null $alcance_descripcion
 * @property Carbon $updated_at
 */
class FeatureFlag extends Model
{
    public const ALCANCE_TODOS = 'todos';

    public const ALCANCE_PLANES = 'planes';

    public const ALCANCE_TALLERES = 'talleres';

    public const ALCANCE_NUEVOS = 'nuevos';

    public const ALCANCE_INTERNO = 'interno';

    /** Cómo se llama cada alcance y qué significa, en el orden en que se ofrecen. */
    public const ALCANCES = [
        self::ALCANCE_TODOS => ['Todos los talleres', 'La función le llega a todos los talleres.'],
        self::ALCANCE_PLANES => ['Solo algunos planes', 'Solo la ven los talleres cuyo plan elijas.'],
        self::ALCANCE_TALLERES => ['Solo algunos talleres', 'Para probarla con unos pocos talleres elegidos.'],
        self::ALCANCE_NUEVOS => ['Talleres nuevos', 'Los que se dieron de alta en los últimos 30 días.'],
        self::ALCANCE_INTERNO => ['Solo equipo interno', 'Nadie de los talleres la ve: solo se prueba desde el panel.'],
    ];

    /** Días desde el alta durante los que un taller cuenta como «nuevo». */
    public const DIAS_DE_TALLER_NUEVO = 30;

    protected $table = 'plataforma.feature_flags';

    /** @var list<string> */
    protected $fillable = ['clave', 'etiqueta', 'descripcion', 'encendido', 'alcance', 'alcance_descripcion'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['encendido' => 'boolean'];
    }

    /**
     * @return BelongsToMany<Plan, $this>
     */
    public function planes(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'plataforma.feature_flag_plan', 'feature_flag_id', 'plan_id');
    }

    /**
     * @return BelongsToMany<Taller, $this>
     */
    public function talleres(): BelongsToMany
    {
        return $this->belongsToMany(Taller::class, 'plataforma.feature_flag_taller', 'feature_flag_id', 'taller_id');
    }

    /**
     * Texto del filtro: etiqueta, clave y descripción.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeBuscar(Builder $consulta, string $texto): void
    {
        $patron = '%'.addcslashes($texto, '\\%_').'%';

        $consulta->where(function (Builder $coincide) use ($patron): void {
            $coincide->where('etiqueta', 'ilike', $patron)
                ->orWhere('clave', 'ilike', $patron)
                ->orWhere('descripcion', 'ilike', $patron);
        });
    }
}
