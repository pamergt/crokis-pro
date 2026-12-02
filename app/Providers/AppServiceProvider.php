<?php

namespace App\Providers;

use App\Http\Middleware\EstablecerTallerActual;
use App\Http\Middleware\ExigirTipoDeUsuario;
use App\Http\Middleware\MostrarPagoVencido;
use App\Http\Middleware\UsarAmbitoDePlataforma;
use App\Models\Seguridad\Usuario;
use App\Services\Acceso\GestorSesiones;
use App\Services\Plataforma\Planes\MoraDelTaller;
use App\Support\Tenencia\ContextoTaller;
use App\View\Composers\ShellAdminComposer;
use App\View\Composers\ShellTallerComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición (o por trabajo de cola): nunca se filtra entre ejecuciones.
        $this->app->scoped(ContextoTaller::class);
        // Lo que se calculó de la mora vale una petición (o un trabajo de cola) y nada más.
        $this->app->scoped(MoraDelTaller::class);
    }

    public function boot(): void
    {
        $this->endurecerElFramework();
        $this->registrarAutenticacion();
        $this->registrarAutorizacion();
        $this->registrarLimites();
        $this->registrarAmbitoDeDatos();
        $this->registrarVistas();
    }

    private function endurecerElFramework(): void
    {
        // En desarrollo y pruebas: prohíbe la carga perezosa y los atributos que no existen.
        Model::shouldBeStrict(! $this->app->isProduction());

        // En producción nadie puede vaciar la base con un comando.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        if ($this->app->isProduction()) {
            // Los enlaces (también los de los correos) salen siempre con APP_URL,
            // nunca con el Host que mande quien hace la petición.
            URL::forceRootUrl((string) config('app.url'));
            URL::forceScheme('https');
        }
    }

    /**
     * Guard `token-sesion`: la identidad sale del token de la cookie,
     * validado contra seguridad.tokens_sesion en cada petición.
     */
    private function registrarAutenticacion(): void
    {
        Auth::viaRequest('token-sesion', static function (Request $request): ?Usuario {
            return app(GestorSesiones::class)->usuarioDe($request);
        });
    }

    /**
     * Los permisos viven en la base. Toda habilidad que coincida con una
     * clave de permiso del rol actual se concede; el resto sigue su curso
     * normal (policies), y lo que nadie concede queda denegado.
     *
     * Un taller con el pago vencido más allá de la gracia queda en solo lectura
     * (`MoraDelTaller`): se le deniegan las habilidades que modifican, salvo las
     * de facturación y ayuda. Lo hace quien tenga el rol que tenga, también
     * quien del equipo de Crokis entró como el taller para dar soporte.
     */
    private function registrarAutorizacion(): void
    {
        Gate::before(static function (Usuario $usuario, string $habilidad): ?bool {
            if ($usuario->esDeTaller() && app(MoraDelTaller::class)->bloquea($habilidad)) {
                return false;
            }

            return $usuario->tienePermiso($habilidad) ? true : null;
        });
    }

    private function registrarVistas(): void
    {
        View::composer('components.layouts.taller', ShellTallerComposer::class);
        View::composer('components.layouts.admin', ShellAdminComposer::class);

        // Al entrar al Inicio con el taller en solo lectura, el Dueño ve el aviso de pago
        // vencido (una vez por sesión). Se engancha a la ruta cuando la petición la encuentra.
        Event::listen(RouteMatched::class, static function (RouteMatched $evento): void {
            if ($evento->route->getName() === 'taller.inicio') {
                $evento->route->middleware(MostrarPagoVencido::class);
            }
        });

        // Las peticiones de actualización de Livewire no pasan por la ruta
        // original: estos middleware se reaplican en cada una, para que el
        // tipo de cuenta, el taller y el ámbito de datos sigan vigentes.
        Livewire::addPersistentMiddleware([
            ExigirTipoDeUsuario::class,
            EstablecerTallerActual::class,
            UsarAmbitoDePlataforma::class,
        ]);
    }

    private function registrarLimites(): void
    {
        RateLimiter::for('acceso', static function (Request $request): Limit {
            return Limit::perMinute((int) config('crokis.acceso.intentos_por_ip_por_minuto'))->by($request->ip());
        });

        // Formularios que disparan correos: más estrictos.
        RateLimiter::for('acceso-correo', static function (Request $request): Limit {
            return Limit::perMinute(6)->by($request->ip());
        });
    }

    /**
     * Mantiene `app.ambito` / `app.taller_id` en la conexión para las
     * políticas de Row-Level Security. En consola (migraciones, seeders,
     * colas, tinker) el ámbito por defecto es la plataforma completa.
     */
    private function registrarAmbitoDeDatos(): void
    {
        Event::listen(ConnectionEstablished::class, function (): void {
            $this->app->make(ContextoTaller::class)->reaplicarEnConexion();
        });

        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            $this->app->make(ContextoTaller::class)->usarPlataforma();
        }

        // El worker descarta las instancias «scoped» antes de cada trabajo:
        // el ámbito se vuelve a fijar. Un trabajo de un taller concreto lo
        // acota él mismo con ContextoTaller::comoTaller().
        Event::listen(JobProcessing::class, function (): void {
            $this->app->make(ContextoTaller::class)->usarPlataforma();
        });
    }
}
