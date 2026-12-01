<?php

namespace App\Livewire\Taller\Configuracion;

use App\Enums\AmbitoRol;
use App\Enums\ClaveRol;
use App\Enums\EstadoMembresia;
use App\Models\Plataforma\Taller;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Rol;
use App\Services\Acceso\GestorInvitaciones;
use App\Services\Usuarios\GestorEquipoTaller;
use App\Support\Tenencia\ContextoTaller;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Configuración → Usuarios y roles: quién está en el taller, con qué rol,
 * y las invitaciones. Ver pide `usuarios.ver`; todo cambio, `usuarios.gestionar`.
 *
 * Las reglas (nadie se toca a sí mismo, el dueño principal es intocable,
 * cupo de usuarios del plan) viven en los servicios; acá solo se muestran
 * bloqueados los controles que esas reglas no dejarían usar.
 */
class Usuarios extends Component
{
    private const ROL_SUGERIDO = ClaveRol::Operario;

    /** Ventana «Invitar usuario» abierta. */
    public bool $invitando = false;

    public string $correo = '';

    public string $rol = self::ROL_SUGERIDO->value;

    /** Confirmación de la última acción («Le mandamos la invitación a…»). */
    #[Locked]
    public ?string $aviso = null;

    /** Cambia cuando una acción falla, para redibujar los selectores con el valor guardado. */
    #[Locked]
    public int $revision = 0;

    /**
     * Corre en cada petición, también en las de actualización de Livewire.
     */
    public function boot(): void
    {
        $this->authorize('usuarios.ver');
    }

    /**
     * Personas del taller: activas primero, luego invitaciones pendientes y al final las desactivadas.
     *
     * @return Collection<int, Membresia>
     */
    #[Computed]
    public function membresias(): Collection
    {
        return $this->taller()->membresias()
            ->with(['usuario', 'rol'])
            ->orderByRaw("case estado when 'activo' then 0 when 'pendiente' then 1 else 2 end")
            ->orderByDesc('es_principal')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Rol>
     */
    #[Computed]
    public function roles(): Collection
    {
        return Rol::query()->deAmbito(AmbitoRol::Taller)->get();
    }

    public function invitar(GestorInvitaciones $invitaciones): void
    {
        $this->authorize('usuarios.gestionar');
        $this->aviso = null;
        $this->correo = trim($this->correo);

        $datos = $this->validate([
            'correo' => ['required', 'string', 'email', 'max:190'],
            'rol' => ['required', 'string', Rule::in($this->roles->pluck('clave'))],
        ], [
            'correo.required' => 'Escribí el correo de la persona.',
            'correo.email' => 'Ese correo no se ve bien. Revisalo.',
            'rol.in' => 'Elegí un rol de la lista.',
        ]);

        $correo = mb_strtolower($datos['correo']);

        $invitaciones->invitarATaller($this->taller(), $correo, $this->roles->firstWhere('clave', $datos['rol']), Auth::user());

        $this->aviso = "Le mandamos la invitación a {$correo}.";
        $this->reset('invitando', 'correo', 'rol');
        unset($this->membresias);
    }

    public function cambiarRol(int $membresiaId, string $claveRol, GestorEquipoTaller $equipo): void
    {
        $this->gestionar(function () use ($membresiaId, $claveRol, $equipo): void {
            $rol = $this->roles->firstWhere('clave', $claveRol)
                ?? throw ValidationException::withMessages(['rol' => 'Ese rol no existe en los talleres.']);

            $equipo->cambiarRol($this->membresia($membresiaId), $rol, Auth::user());
        });
    }

    public function desactivar(int $membresiaId, GestorEquipoTaller $equipo): void
    {
        $this->gestionar(function () use ($membresiaId, $equipo): void {
            $membresia = $this->membresia($membresiaId);

            // A una invitación pendiente solo se le puede reenviar el correo, como en la lista.
            if ($membresia->estado === EstadoMembresia::Activo) {
                $equipo->desactivar($membresia, Auth::user());
            }
        });
    }

    public function reactivar(int $membresiaId, GestorEquipoTaller $equipo): void
    {
        $this->gestionar(fn () => $equipo->reactivar($this->membresia($membresiaId), Auth::user()));
    }

    public function reenviar(int $membresiaId, GestorInvitaciones $invitaciones): void
    {
        $this->gestionar(function () use ($membresiaId, $invitaciones): void {
            $membresia = $this->membresia($membresiaId);

            // Una persona desactivada no vuelve a entrar por un enlace viejo: primero se reactiva.
            if ($membresia->estado !== EstadoMembresia::Pendiente) {
                throw ValidationException::withMessages(['invitacion' => 'Esa persona no tiene una invitación pendiente.']);
            }

            $invitaciones->reenviar($membresia->usuario, $this->taller(), Auth::user());

            $this->aviso = "Le reenviamos la invitación a {$membresia->usuario->correo}.";
        });
    }

    public function render(): View
    {
        $membresias = $this->membresias;

        return view('livewire.taller.configuracion.usuarios', [
            'yo' => Auth::id(),
            'puedeGestionar' => Auth::user()->can('usuarios.gestionar'),
            'rolSugerido' => self::ROL_SUGERIDO->value,
            'resumen' => self::resumen($membresias),
            'conteoPorRol' => $membresias->countBy('rol_id'),
        ]);
    }

    /**
     * Ejecuta un cambio sobre el equipo. Si una regla lo impide, el motivo
     * se muestra arriba de la lista en vez de romper la pantalla.
     */
    private function gestionar(Closure $accion): void
    {
        $this->authorize('usuarios.gestionar');
        $this->resetValidation();
        $this->aviso = null;

        try {
            $accion();
        } catch (ValidationException $error) {
            $this->addError('equipo', Arr::first(Arr::flatten($error->errors())));
            $this->revision++;
        }

        unset($this->membresias);
    }

    /**
     * La membresía se busca siempre dentro del taller actual: un id de otro taller no existe acá.
     */
    private function membresia(int $id): Membresia
    {
        return $this->taller()->membresias()->with(['usuario', 'rol', 'taller'])->whereKey($id)->firstOrFail();
    }

    private function taller(): Taller
    {
        return app(ContextoTaller::class)->taller() ?? abort(403);
    }

    /**
     * «3 activos · 1 invitación pendiente · 5 en total».
     *
     * @param  Collection<int, Membresia>  $membresias
     */
    private static function resumen(Collection $membresias): string
    {
        $activos = $membresias->where('estado', EstadoMembresia::Activo)->count();
        $pendientes = $membresias->where('estado', EstadoMembresia::Pendiente)->count();

        return implode(' · ', [
            $activos === 1 ? '1 activo' : "{$activos} activos",
            $pendientes === 1 ? '1 invitación pendiente' : "{$pendientes} invitaciones pendientes",
            "{$membresias->count()} en total",
        ]);
    }
}
