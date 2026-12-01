<?php

namespace App\Models\Seguridad;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoUsuario;
use App\Enums\TipoUsuario;
use App\Models\Comunicacion\Notificacion;
use App\Models\Concerns\TieneUuid;
use App\Models\Plataforma\Taller;
use App\Support\Tenencia\ContextoTaller;
use Database\Factories\Seguridad\UsuarioFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Una persona con acceso al sistema: del equipo de un taller o del equipo
 * interno de Crokis. El rol en un taller vive en la membresía.
 *
 * @property int $id
 * @property string $uuid
 * @property string $nombre
 * @property string $correo
 * @property string|null $telefono
 * @property string|null $password
 * @property TipoUsuario $tipo
 * @property EstadoUsuario $estado
 * @property int|null $rol_interno_id
 * @property string|null $foto_ruta
 * @property Carbon|null $activado_at
 * @property Carbon|null $ultimo_ingreso_at
 * @property string|null $ultimo_ingreso_ip
 * @property Carbon|null $password_cambiada_at
 */
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable, SoftDeletes, TieneUuid;

    protected $table = 'seguridad.usuarios';

    /**
     * Tipo, estado, rol y contraseña nunca se asignan en masa: los cambian
     * los servicios de acceso con `forceFill`, después de validar permisos.
     *
     * @var list<string>
     */
    protected $fillable = ['nombre', 'correo', 'telefono', 'foto_ruta'];

    /** @var list<string> */
    protected $hidden = ['password'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoUsuario::class,
            'estado' => EstadoUsuario::class,
            'password' => 'hashed',
            'activado_at' => 'datetime',
            'ultimo_ingreso_at' => 'datetime',
            'password_cambiada_at' => 'datetime',
        ];
    }

    protected static function newFactory(): UsuarioFactory
    {
        return UsuarioFactory::new();
    }

    /**
     * El correo se guarda siempre en minúsculas y sin espacios.
     *
     * @return Attribute<string, string>
     */
    protected function correo(): Attribute
    {
        return Attribute::make(
            set: static fn (string $valor): string => mb_strtolower(trim($valor)),
        );
    }

    // --- Relaciones -------------------------------------------------------

    /**
     * @return BelongsTo<Rol, $this>
     */
    public function rolInterno(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_interno_id');
    }

    /**
     * @return HasMany<Membresia, $this>
     */
    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class);
    }

    /**
     * @return BelongsToMany<Taller, $this>
     */
    public function talleres(): BelongsToMany
    {
        return $this->belongsToMany(Taller::class, 'seguridad.membresias')
            ->withPivot(['rol_id', 'estado', 'es_principal'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<TokenSesion, $this>
     */
    public function tokensSesion(): HasMany
    {
        return $this->hasMany(TokenSesion::class);
    }

    /**
     * @return HasMany<DispositivoConfianza, $this>
     */
    public function dispositivos(): HasMany
    {
        return $this->hasMany(DispositivoConfianza::class);
    }

    /**
     * @return HasMany<Notificacion, $this>
     */
    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class);
    }

    // --- Estado -----------------------------------------------------------

    public function esInterno(): bool
    {
        return $this->tipo === TipoUsuario::Interno;
    }

    public function esDeTaller(): bool
    {
        return $this->tipo === TipoUsuario::Taller;
    }

    public function estaActivo(): bool
    {
        return $this->estado === EstadoUsuario::Activo;
    }

    /**
     * Membresías con las que hoy puede entrar: activa en un taller que no está eliminado.
     *
     * @return HasMany<Membresia, $this>
     */
    public function membresiasVigentes(): HasMany
    {
        return $this->membresias()
            ->where('estado', EstadoMembresia::Activo)
            ->whereHas('taller');
    }

    // --- Presentación -----------------------------------------------------

    /**
     * Dos letras para el avatar: iniciales de las palabras de más de dos letras.
     */
    public function iniciales(): string
    {
        return self::inicialesDe($this->nombre);
    }

    public static function inicialesDe(string $nombre): string
    {
        $palabras = array_values(array_filter(
            preg_split('/\s+/u', trim($nombre)) ?: [],
            static fn (string $palabra): bool => mb_strlen($palabra) > 2,
        ));

        $letras = implode('', array_map(
            static fn (string $palabra): string => mb_substr($palabra, 0, 1),
            array_slice($palabras, 0, 2),
        ));

        return mb_strtoupper($letras !== '' ? $letras : mb_substr(trim($nombre), 0, 2));
    }

    public function primerNombre(): string
    {
        return explode(' ', trim($this->nombre))[0];
    }

    // --- Permisos ---------------------------------------------------------

    /**
     * Rol con el que actúa ahora: el interno, o el de su membresía en el taller del contexto.
     */
    public function rolActual(): ?Rol
    {
        if ($this->esInterno()) {
            return $this->rolInterno;
        }

        $membresia = app(ContextoTaller::class)->membresia();

        if ($membresia === null || $membresia->usuario_id !== $this->getKey()) {
            return null;
        }

        return $membresia->rol;
    }

    public function tienePermiso(string $clave): bool
    {
        if (! $this->estaActivo()) {
            return false;
        }

        return $this->rolActual()?->permite($clave) ?? false;
    }

    // --- Integración con el framework --------------------------------------

    public function getEmailForPasswordReset(): string
    {
        return $this->correo;
    }

    public function routeNotificationForMail(): string
    {
        return $this->correo;
    }

    /**
     * No se usa el «remember me» del framework: la sesión recordada es un
     * token propio, hasheado y revocable (seguridad.tokens_sesion).
     */
    public function getRememberTokenName(): string
    {
        return '';
    }
}
