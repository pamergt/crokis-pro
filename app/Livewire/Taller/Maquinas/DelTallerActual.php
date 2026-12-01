<?php

namespace App\Livewire\Taller\Maquinas;

use App\Models\Plataforma\Taller;
use App\Models\Produccion\Maquina;
use App\Models\Seguridad\Usuario;
use App\Support\Tenencia\ContextoTaller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Lo que comparten las pantallas de «Máquinas y capacidad»: el taller y la
 * persona de la petición, y cómo buscar una máquina por el uuid que manda el
 * navegador (siempre dentro del taller: el id numérico no sale del servidor).
 */
trait DelTallerActual
{
    protected function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }

    protected function usuario(): Usuario
    {
        return Auth::user();
    }

    protected function maquina(string $uuid): Maquina
    {
        abort_unless(Str::isUuid($uuid), 404);

        return Maquina::query()->where('uuid', $uuid)->firstOrFail();
    }
}
