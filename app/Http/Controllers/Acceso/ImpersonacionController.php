<?php

namespace App\Http\Controllers\Acceso;

use App\Http\Controllers\Controller;
use App\Services\Acceso\GestorImpersonacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Salida de «Entrar como este taller». Entrar se hace desde el panel admin
 * (Talleres); acá solo se vuelve.
 */
final class ImpersonacionController extends Controller
{
    public function __construct(private readonly GestorImpersonacion $impersonacion) {}

    public function terminar(Request $request): RedirectResponse
    {
        try {
            return redirect()->to($this->impersonacion->terminar($request));
        } catch (ValidationException) {
            // No había impersonación en curso: no hay nada que cerrar.
            return redirect()->route('taller.inicio');
        }
    }
}
