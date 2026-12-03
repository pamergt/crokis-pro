<?php

namespace App\Models\Plataforma;

use App\Enums\EstadoMembresia;
use App\Enums\EstadoTaller;
use App\Models\Comunicacion\PlantillaMensaje;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Membresia;
use App\Models\Seguridad\Usuario;
use App\Support\Marca\PaletaDeMarca;
use Database\Factories\Plataforma\TallerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Un taller cliente de Crokis: el tenant. Todo dato operativo cuelga de acá.
 *
 * @property int $id
 * @property string $uuid
 * @property string $nombre
 * @property string|null $descripcion
 * @property string|null $nit
 * @property string|null $departamento
 * @property string|null $municipio_zona
 * @property string|null $direccion
 * @property string|null $radio_entrega
 * @property list<string> $zonas_entrega
 * @property string|null $telefono
 * @property string|null $whatsapp
 * @property string|null $correo
 * @property string|null $logo_ruta
 * @property string|null $color_marca `#RRGGBB` con que se pinta el workspace; nulo = el color de Crokis
 * @property EstadoTaller $estado
 * @property EstadoTaller|null $estado_previo
 * @property Carbon|null $suspendido_at
 * @property string|null $motivo_suspension
 * @property Carbon|null $ultima_actividad_at
 * @property Carbon|null $onboarding_completado_at
 * @property string $moneda
 * @property string $iva_modo
 * @property string $iva_porcentaje
 * @property bool $redondear_totales
 * @property string $formato_fecha
 * @property string $formato_numero
 * @property string $zona_horaria
 * @property Carbon $created_at
 */
class Taller extends Model
{
    /** @use HasFactory<TallerFactory> */
    use HasFactory, SoftDeletes, TieneUuid;

    public const RADIOS_ENTREGA = [
        '5' => '5 km',
        '10' => '10 km',
        '15' => '15 km',
        '25' => '25 km',
        'ciudad' => 'Toda la ciudad',
        'pais' => 'Todo el país',
    ];

    public const MODOS_IVA = [
        'incluido' => 'IVA 12% incluido',
        'separado' => 'IVA 12% por separado',
        'sin_iva' => 'Sin IVA',
    ];

    protected $table = 'plataforma.talleres';

    /**
     * Estado, suspensión y correlativos no se asignan en masa.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nombre', 'descripcion', 'nit', 'departamento', 'municipio_zona', 'direccion',
        'latitud', 'longitud', 'radio_entrega', 'zonas_entrega', 'telefono', 'whatsapp',
        'correo', 'logo_ruta', 'color_marca', 'iva_modo', 'redondear_totales', 'formato_fecha',
        'formato_numero', 'zona_horaria',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoTaller::class,
            'estado_previo' => EstadoTaller::class,
            'zonas_entrega' => 'array',
            'redondear_totales' => 'boolean',
            'suspendido_at' => 'datetime',
            'ultima_actividad_at' => 'datetime',
            'onboarding_completado_at' => 'datetime',
        ];
    }

    protected static function newFactory(): TallerFactory
    {
        return TallerFactory::new();
    }

    /**
     * @return HasMany<Membresia, $this>
     */
    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class);
    }

    /**
     * @return HasMany<TallerHorario, $this>
     */
    public function horarios(): HasMany
    {
        return $this->hasMany(TallerHorario::class)->orderBy('dia_semana');
    }

    /**
     * @return HasMany<Suscripcion, $this>
     */
    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class);
    }

    /**
     * @return HasOne<Suscripcion, $this>
     */
    public function suscripcionVigente(): HasOne
    {
        return $this->hasOne(Suscripcion::class)->where('vigente', true);
    }

    /**
     * @return HasMany<Factura, $this>
     */
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }

    /**
     * @return HasMany<MetodoPago, $this>
     */
    public function metodosPago(): HasMany
    {
        return $this->hasMany(MetodoPago::class);
    }

    /**
     * @return HasMany<PlantillaMensaje, $this>
     */
    public function plantillasMensaje(): HasMany
    {
        return $this->hasMany(PlantillaMensaje::class);
    }

    /**
     * Verdadero si el plan del taller ya no admite a otra persona. Cuentan
     * las membresías activas y las pendientes; las desactivadas no.
     */
    public function cupoDeUsuariosAgotado(): bool
    {
        $limite = $this->limiteDeUsuarios();

        return $limite !== null
            && $this->membresias()->where('estado', '!=', EstadoMembresia::Desactivado)->count() >= $limite;
    }

    /**
     * Máximo de usuarios del plan vigente; nulo = sin límite.
     */
    public function limiteDeUsuarios(): ?int
    {
        return $this->suscripcionVigente()->with('plan')->first()?->plan?->limite_usuarios;
    }

    /**
     * La paleta con que se pinta el workspace de este taller; nula si no eligió color de marca
     * (o el guardado no es un `#RRGGBB`), y entonces queda el aspecto de Crokis.
     */
    public function paletaDeMarca(): ?PaletaDeMarca
    {
        return PaletaDeMarca::intentar($this->color_marca);
    }

    public function estaSuspendido(): bool
    {
        return $this->estado === EstadoTaller::Suspendido;
    }

    public function iniciales(): string
    {
        return Usuario::inicialesDe($this->nombre);
    }
}
