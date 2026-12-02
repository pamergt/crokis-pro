<?php

use App\Http\Middleware\CabecerasDeSeguridad;
use App\Http\Middleware\EstablecerTallerActual;
use App\Http\Middleware\ExigirTipoDeUsuario;
use App\Http\Middleware\LlevarAlAsistenteDeAlta;
use App\Http\Middleware\MostrarPagoVencido;
use App\Http\Middleware\UsarAmbitoDePlataforma;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Workspace del taller: sesión válida, cuenta de taller y taller elegido.
            Route::middleware(['web', 'auth', 'tipo:taller', 'taller.actual'])
                ->name('taller.')
                ->group(base_path('routes/taller.php'));

            // Panel admin de Crokis: sesión válida, cuenta interna, datos de toda la plataforma.
            Route::middleware(['web', 'auth', 'tipo:interno', 'ambito.plataforma'])
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [CabecerasDeSeguridad::class]);

        // Solo se atienden peticiones al host de APP_URL: un Host forjado no
        // puede colarse en los enlaces que la aplicación genera.
        $middleware->trustHosts(
            at: fn (): array => ['^'.preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST)).'$'],
            subdomains: false,
        );

        $middleware->alias([
            'tipo' => ExigirTipoDeUsuario::class,
            'taller.actual' => EstablecerTallerActual::class,
            'alta.pendiente' => LlevarAlAsistenteDeAlta::class,
            'pago.vencido' => MostrarPagoVencido::class,
            'ambito.plataforma' => UsarAmbitoDePlataforma::class,
        ]);

        $middleware->redirectGuestsTo(fn (): string => route('acceso.ingresar'));
        $middleware->redirectUsersTo(
            fn (Request $request): string => $request->user()?->esInterno()
                ? route('admin.inicio')
                : route('taller.inicio'),
        );

        // El tipo de cuenta, el taller y el ámbito se fijan después de autenticar
        // y antes de resolver bindings de ruta y permisos (`can:`).
        foreach ([ExigirTipoDeUsuario::class, EstablecerTallerActual::class, UsarAmbitoDePlataforma::class] as $propio) {
            $middleware->prependToPriorityList(SubstituteBindings::class, $propio);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
