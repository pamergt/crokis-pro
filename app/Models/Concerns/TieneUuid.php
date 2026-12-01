<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Identificador público para las URL. El `id` numérico nunca sale del
 * servidor, así nadie puede recorrer registros sumando uno.
 *
 * @property string $uuid
 */
trait TieneUuid
{
    public static function bootTieneUuid(): void
    {
        static::creating(function (self $modelo): void {
            $modelo->uuid ??= (string) Str::uuid7();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
