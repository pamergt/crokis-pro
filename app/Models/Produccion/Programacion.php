<?php

namespace App\Models\Produccion;

use App\Enums\EstadoDeProgramacion;
use App\Enums\EstadoPedido;
use App\Models\Concerns\PerteneceATaller;
use App\Models\Concerns\TieneUuid;
use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Pedido;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trabajo de un pedido programado en una máquina, un día, con su
 * responsable. Sin máquina o sin fecha está en la bandeja «sin asignar».
 * Un pedido puede tener varios.
 *
 * @property int $id
 * @property string $uuid
 * @property int $taller_id
 * @property int $pedido_id
 * @property int|null $maquina_id
 * @property int|null $responsable_id
 * @property Carbon|null $fecha
 * @property int $horas
 * @property int|null $estacion
 * @property EstadoDeProgramacion $estado
 * @property-read Pedido $pedido
 * @property-read Maquina|null $maquina
 * @property-read Usuario|null $responsable
 */
class Programacion extends Model
{
    use PerteneceATaller, TieneUuid;

    /** Estados del pedido en los que se le programan trabajos: aprobado o ya en producción. */
    public const PEDIDOS_PROGRAMABLES = [EstadoPedido::Aprobado, EstadoPedido::EnProduccion];

    protected $table = 'produccion.programaciones';

    /**
     * El estado no se asigna en masa: lo mueve el programador de producción.
     *
     * @var list<string>
     */
    protected $fillable = ['taller_id', 'pedido_id', 'maquina_id', 'responsable_id', 'fecha', 'horas', 'estacion'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fecha' => 'date', 'estado' => EstadoDeProgramacion::class];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * @return BelongsTo<Maquina, $this>
     */
    public function maquina(): BelongsTo
    {
        return $this->belongsTo(Maquina::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_id')->withTrashed();
    }

    /**
     * Una copia es otro trabajo: no hereda el uuid del original.
     *
     * @param  list<string>|null  $except
     */
    public function replicate(?array $except = null): static
    {
        return parent::replicate([...($except ?? []), 'uuid']);
    }

    /**
     * Ya tiene máquina y día: está en la agenda.
     */
    public function estaAsignada(): bool
    {
        return $this->maquina_id !== null && $this->fecha !== null;
    }

    /**
     * En la agenda, con máquina y día.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeAsignadas(Builder $consulta): void
    {
        $consulta->whereNotNull($this->qualifyColumn('maquina_id'))->whereNotNull($this->qualifyColumn('fecha'));
    }

    /**
     * En la bandeja: le falta la máquina o el día. Un trabajo terminado ya no se agenda.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeSinAsignar(Builder $consulta): void
    {
        $consulta
            ->where($this->qualifyColumn('estado'), '!=', EstadoDeProgramacion::Terminada->value)
            ->where(fn (Builder $falta) => $falta
                ->whereNull($this->qualifyColumn('maquina_id'))
                ->orWhereNull($this->qualifyColumn('fecha')));
    }

    /**
     * De un pedido que sigue en pie: ni borrado, ni borrador, ni rechazado.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeDePedidoVigente(Builder $consulta): void
    {
        $consulta->whereHas('pedido', static fn (Builder $pedidos) => $pedidos->whereNotIn('estado', EstadoPedido::descartados()));
    }

    /**
     * Los trabajos de un rango de fechas, ambos extremos incluidos.
     *
     * @param  Builder<self>  $consulta
     */
    public function scopeEntre(Builder $consulta, CarbonInterface $desde, CarbonInterface $hasta): void
    {
        $consulta->whereBetween($this->qualifyColumn('fecha'), [$desde->toDateString(), $hasta->toDateString()]);
    }

    /**
     * @param  Builder<self>  $consulta
     */
    public function scopeDelResponsable(Builder $consulta, Usuario $usuario): void
    {
        $consulta->where($this->qualifyColumn('responsable_id'), $usuario->getKey());
    }
}
