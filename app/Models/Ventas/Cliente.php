<?php

namespace App\Models\Ventas;

use App\Enums\FormaDePago;
use App\Enums\TipoCliente;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Cliente del taller: un registro interno, no una persona que inicia sesión.
 *
 * `tipo` y `forma_pago` se guardan como texto (los pedidos copian `forma_pago`
 * tal cual); para el nombre que se muestra, ver `tipoCliente()` y `formaDePago()`.
 *
 * @property int $id
 * @property int $taller_id
 * @property string $uuid
 * @property string $nombre
 * @property string $tipo
 * @property string|null $contacto
 * @property string|null $puesto
 * @property string $telefono
 * @property string|null $correo
 * @property string|null $nit
 * @property string|null $direccion
 * @property string $forma_pago
 * @property Carbon $created_at
 */
class Cliente extends Model
{
    use PerteneceATaller, SoftDeletes, TieneUuid;

    protected $table = 'ventas.clientes';

    /** @var list<string> */
    protected $fillable = ['taller_id', 'nombre', 'tipo', 'contacto', 'puesto', 'telefono', 'correo', 'nit', 'direccion', 'forma_pago'];

    /**
     * Notas internas, de la más reciente a la más antigua.
     *
     * @return HasMany<NotaCliente, $this>
     */
    public function notas(): HasMany
    {
        return $this->hasMany(NotaCliente::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<PrecioCliente, $this>
     */
    public function precios(): HasMany
    {
        return $this->hasMany(PrecioCliente::class);
    }

    /**
     * @return HasMany<Pedido, $this>
     */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function tipoCliente(): TipoCliente
    {
        return TipoCliente::from($this->tipo);
    }

    public function formaDePago(): FormaDePago
    {
        return FormaDePago::from($this->forma_pago);
    }

    /**
     * Dos letras para el avatar, con la misma regla que usuarios y talleres.
     */
    public function iniciales(): string
    {
        return Usuario::inicialesDe($this->nombre);
    }

    /**
     * Las dos primeras palabras del nombre («Colegio Belén»), para frases
     * como «Ver todos los pedidos de Colegio Belén».
     */
    public function nombreCorto(): string
    {
        return implode(' ', array_slice(preg_split('/\s+/u', trim($this->nombre)) ?: [], 0, 2));
    }
}
