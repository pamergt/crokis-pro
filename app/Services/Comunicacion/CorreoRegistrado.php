<?php

namespace App\Services\Comunicacion;

/**
 * Notificación por correo que deja su rastro en `comunicacion.envios_correo`
 * cuando sale de verdad (lo hace `App\Listeners\RegistrarEnvioDeCorreo`).
 */
interface CorreoRegistrado
{
    /**
     * Clave del correo: la de su plantilla, si tiene una (`activacion`), o la
     * que lo identifica en el registro (`codigo`).
     */
    public function claveDeCorreo(): string;

    /**
     * Taller al que pertenece el correo, si es de uno.
     */
    public function tallerDeCorreo(): ?int;
}
