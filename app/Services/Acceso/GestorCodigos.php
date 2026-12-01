<?php

namespace App\Services\Acceso;

use App\Models\Seguridad\CodigoVerificacion;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\CodigoDeVerificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Códigos de la verificación en dos pasos. Se guardan como HMAC con la
 * clave de la aplicación: quien lea la base no puede recuperar el código.
 */
final class GestorCodigos
{
    /**
     * Genera un código nuevo, invalida los anteriores y lo manda por correo.
     *
     * @return bool falso si hay que esperar antes de pedir otro
     */
    public function enviar(Usuario $usuario, Request $request, string $proposito = CodigoVerificacion::PROPOSITO_INGRESO): bool
    {
        if ($this->segundosParaReenviar($usuario) > 0 || $this->superoElLimitePorHora($usuario)) {
            return false;
        }

        $this->invalidarPendientes($usuario, $proposito);

        $digitos = (int) config('crokis.acceso.codigo.digitos');
        $minutos = (int) config('crokis.acceso.codigo.minutos_vigencia');
        $codigo = str_pad((string) random_int(0, (10 ** $digitos) - 1), $digitos, '0', STR_PAD_LEFT);

        CodigoVerificacion::query()->create([
            'usuario_id' => $usuario->getKey(),
            'proposito' => $proposito,
            'codigo_hash' => $this->hash($codigo),
            'ip' => $request->ip(),
            'expira_at' => now()->addMinutes($minutos),
        ]);

        RateLimiter::hit($this->claveDeEspera($usuario), (int) config('crokis.acceso.codigo.segundos_entre_envios'));
        RateLimiter::hit($this->claveDeHora($usuario), 3600);

        $usuario->notify(new CodigoDeVerificacion($codigo, $minutos));

        return true;
    }

    /**
     * Comprueba el código. Cada intento cuenta; al agotar los intentos el código muere.
     */
    public function verificar(Usuario $usuario, string $codigo, string $proposito = CodigoVerificacion::PROPOSITO_INGRESO): bool
    {
        $registro = $this->vigente($usuario, $proposito);

        if ($registro === null) {
            return false;
        }

        $maximos = (int) config('crokis.acceso.codigo.intentos_maximos');
        $pendiente = fn () => CodigoVerificacion::query()->whereKey($registro->getKey())->whereNull('consumido_at');

        // El intento se reserva en una sola sentencia: aunque lleguen muchas
        // peticiones a la vez, solo cuentan las que caben en el límite.
        if ($pendiente()->where('intentos', '<', $maximos)->increment('intentos') === 0) {
            return false;
        }

        if (! hash_equals($registro->codigo_hash, $this->hash($codigo))) {
            $pendiente()->where('intentos', '>=', $maximos)->update(['consumido_at' => now()]);

            return false;
        }

        // Y se consume igual: el mismo código no abre dos sesiones.
        if ($pendiente()->update(['consumido_at' => now()]) === 0) {
            return false;
        }

        // Un código ya usado no debe frenar el siguiente ingreso desde otro navegador.
        RateLimiter::clear($this->claveDeEspera($usuario));

        return true;
    }

    public function vigente(Usuario $usuario, string $proposito = CodigoVerificacion::PROPOSITO_INGRESO): ?CodigoVerificacion
    {
        return CodigoVerificacion::query()
            ->where('usuario_id', $usuario->getKey())
            ->where('proposito', $proposito)
            ->whereNull('consumido_at')
            ->where('expira_at', '>', now())
            ->latest('id')
            ->first();
    }

    public function segundosParaReenviar(Usuario $usuario): int
    {
        $clave = $this->claveDeEspera($usuario);

        return RateLimiter::tooManyAttempts($clave, 1) ? RateLimiter::availableIn($clave) : 0;
    }

    private function superoElLimitePorHora(Usuario $usuario): bool
    {
        return RateLimiter::tooManyAttempts(
            $this->claveDeHora($usuario),
            (int) config('crokis.acceso.codigo.envios_por_hora'),
        );
    }

    private function invalidarPendientes(Usuario $usuario, string $proposito): void
    {
        CodigoVerificacion::query()
            ->where('usuario_id', $usuario->getKey())
            ->where('proposito', $proposito)
            ->whereNull('consumido_at')
            ->update(['consumido_at' => now()]);
    }

    private function hash(string $codigo): string
    {
        return hash_hmac('sha256', $codigo, (string) config('app.key'));
    }

    private function claveDeEspera(Usuario $usuario): string
    {
        return 'acceso:codigo:espera:'.$usuario->getKey();
    }

    private function claveDeHora(Usuario $usuario): string
    {
        return 'acceso:codigo:hora:'.$usuario->getKey();
    }
}
