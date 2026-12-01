<?php

namespace App\Models\Concerns;

use App\Models\Plataforma\Taller;
use App\Models\Scopes\AlcanceTaller;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Para modelos cuyas filas pertenecen a un solo taller (columna `taller_id`).
 *
 * @property int $taller_id
 */
trait PerteneceATaller
{
    public static function bootPerteneceATaller(): void
    {
        static::addGlobalScope(new AlcanceTaller);

        static::creating(function (self $modelo): void {
            if ($modelo->taller_id !== null) {
                return;
            }

            $tallerId = app(ContextoTaller::class)->tallerId();

            if ($tallerId === null) {
                throw new LogicException(
                    'No se puede crear '.static::class.' sin un taller en el contexto ni un taller_id explícito.'
                );
            }

            $modelo->taller_id = $tallerId;
        });
    }

    /**
     * @return BelongsTo<Taller, $this>
     */
    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }
}
