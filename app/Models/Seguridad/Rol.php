<?php

namespace App\Models\Seguridad;

use App\Enums\AmbitoRol;
use App\Enums\ClaveRol;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

/**
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property AmbitoRol $ambito
 * @property string $descripcion
 * @property string|null $limite
 * @property int $orden
 */
class Rol extends Model
{
    protected $table = 'seguridad.roles';

    /** @var list<string> */
    protected $fillable = ['clave', 'nombre', 'ambito', 'descripcion', 'limite', 'orden'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ambito' => AmbitoRol::class];
    }

    /**
     * @return BelongsToMany<Permiso, $this>
     */
    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'seguridad.rol_permiso', 'rol_id', 'permiso_id');
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeDeAmbito(Builder $consulta, AmbitoRol $ambito): void
    {
        $consulta->where('ambito', $ambito)->orderBy('orden');
    }

    public static function porClave(ClaveRol $clave): self
    {
        return self::query()->where('clave', $clave->value)->firstOrFail();
    }

    /**
     * Nombre de una palabra para espacios chicos: «Paolo López · Administrador».
     */
    public function nombreCorto(): string
    {
        return match ($this->clave) {
            ClaveRol::Dueno->value => 'Administrador',
            ClaveRol::Gerente->value => 'Gerente',
            ClaveRol::Ventas->value => 'Ventas',
            default => $this->nombre,
        };
    }

    public function es(ClaveRol $clave): bool
    {
        return $this->clave === $clave->value;
    }

    /**
     * Claves de los permisos del rol. Se guardan en caché porque se
     * consultan en cada petición; se olvidan al cambiar la asignación.
     *
     * @return list<string>
     */
    public function clavesDePermisos(): array
    {
        return Cache::rememberForever(
            self::claveDeCache($this->getKey()),
            fn (): array => $this->permisos()->orderBy('clave')->pluck('clave')->all(),
        );
    }

    public function permite(string $clave): bool
    {
        return in_array($clave, $this->clavesDePermisos(), true);
    }

    /**
     * @param  list<int>  $permisoIds
     */
    public function sincronizarPermisos(array $permisoIds): void
    {
        $this->permisos()->sync($permisoIds);
        Cache::forget(self::claveDeCache($this->getKey()));
    }

    private static function claveDeCache(int $rolId): string
    {
        return "seguridad:rol:{$rolId}:permisos";
    }
}
