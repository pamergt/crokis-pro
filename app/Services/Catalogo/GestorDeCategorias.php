<?php

namespace App\Services\Catalogo;

use App\Models\Catalogo\Caracteristica;
use App\Models\Catalogo\Categoria;
use App\Models\Catalogo\Tecnica;
use App\Models\Seguridad\Usuario;
use App\Services\Auditoria\Bitacora;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Categorías del catálogo del taller y las características que definen.
 *
 * Una categoría es una técnica del taller: agrupa sus servicios y decide qué
 * hay que definir en cada trabajo. Quien llama ya comprobó el permiso
 * `catalogo.gestionar`; acá cada cambio deja su rastro en la bitácora.
 */
final class GestorDeCategorias
{
    /** Prefijo de la selección de una categoría que ya existe en el taller. */
    public const CATEGORIA = 'c:';

    /** Prefijo de la selección de una técnica que el taller todavía no convirtió en categoría. */
    public const TECNICA = 't:';

    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * Crea la categoría con ese nombre, o devuelve la que ya existe: el nombre
     * es único en el taller sin distinguir mayúsculas ni tildes. Una categoría
     * nueva toma la técnica de la lista que se llame igual (o «Otra técnica»)
     * y arranca con las características de esa técnica.
     */
    public function crear(string $nombre, ?Usuario $actor = null): Categoria
    {
        $nombre = Str::squish($nombre);

        if ($existente = $this->conNombre($nombre)) {
            return $existente;
        }

        try {
            $categoria = DB::transaction(fn (): Categoria => $this->insertar($nombre));
        } catch (UniqueConstraintViolationException) {
            // Otra persona la creó justo ahora: es la misma categoría.
            return $this->conNombre($nombre) ?? throw ValidationException::withMessages(['nuevaCategoria' => 'Esa categoría ya existe.']);
        }

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'catalogo.categoria_creada',
            "Creó la categoría «{$categoria->nombre}» del catálogo",
            sujeto: $categoria,
            actor: $actor,
        );

        return $categoria;
    }

    /**
     * La categoría de una selección del editor: «c:{uuid}» de una del taller
     * o «t:{clave}» de una técnica, que se convierte en categoría al elegirla.
     *
     * @throws ValidationException
     */
    public function resolver(string $seleccion, ?Usuario $actor = null): Categoria
    {
        if (str_starts_with($seleccion, self::CATEGORIA)) {
            $uuid = substr($seleccion, strlen(self::CATEGORIA));

            if (Str::isUuid($uuid) && $categoria = Categoria::query()->where('uuid', $uuid)->first()) {
                return $categoria;
            }
        }

        if (str_starts_with($seleccion, self::TECNICA)) {
            $tecnica = Tecnica::query()->activas()->where('clave', substr($seleccion, strlen(self::TECNICA)))->first();

            if ($tecnica !== null) {
                return $this->crear($tecnica->nombre, $actor);
            }
        }

        throw ValidationException::withMessages(['categoria' => 'Elegí una categoría de la lista.']);
    }

    /**
     * Marca o desmarca una característica: aplica a todos los servicios de la
     * categoría. Los valores que ya escribieron se conservan, por si la vuelven a marcar.
     *
     * @throws ValidationException
     */
    public function alternarCaracteristica(Categoria $categoria, string $clave, ?Usuario $actor = null): void
    {
        $caracteristica = Caracteristica::query()->where('clave', $clave)->first()
            ?? throw ValidationException::withMessages(['caracteristica' => 'Esa característica no existe.']);

        $antes = $categoria->caracteristicas()->pluck('clave')->all();

        if (in_array($clave, $antes, true)) {
            $categoria->caracteristicas()->detach($caracteristica->getKey());
        } else {
            $orden = (int) $categoria->caracteristicas()->max('categoria_caracteristica.orden');
            $categoria->caracteristicas()->attach($caracteristica->getKey(), ['orden' => $orden + 1, 'taller_id' => $categoria->taller_id]);
        }

        $despues = $categoria->caracteristicas()->pluck('clave')->all();

        $this->bitacora->registrar(
            Bitacora::CATEGORIA_TALLER,
            'catalogo.caracteristicas_actualizadas',
            "Cambió las características de la categoría «{$categoria->nombre}»",
            sujeto: $categoria,
            datos: ['caracteristicas' => ['antes' => $antes, 'despues' => $despues]],
            actor: $actor,
        );
    }

    private function insertar(string $nombre): Categoria
    {
        $tecnica = $this->tecnicaDe($nombre);

        $categoria = Categoria::query()->create([
            'tecnica_id' => $tecnica?->getKey(),
            'nombre' => $nombre,
            'orden' => (int) Categoria::query()->max('orden') + 1,
        ]);

        $claves = CaracteristicasPorDefecto::para($tecnica?->clave);
        $ids = Caracteristica::query()->whereIn('clave', $claves)->pluck('id', 'clave');

        foreach ($claves as $orden => $clave) {
            if (isset($ids[$clave])) {
                $categoria->caracteristicas()->attach($ids[$clave], ['orden' => $orden + 1, 'taller_id' => $categoria->taller_id]);
            }
        }

        return $categoria;
    }

    private function conNombre(string $nombre): ?Categoria
    {
        $buscado = self::sinTildes($nombre);

        return Categoria::query()->get()->first(fn (Categoria $categoria): bool => self::sinTildes($categoria->nombre) === $buscado);
    }

    /**
     * La técnica de la lista que se llama igual; si ninguna, «Otra técnica».
     */
    private function tecnicaDe(string $nombre): ?Tecnica
    {
        $tecnicas = Tecnica::query()->activas()->get();
        $buscado = self::sinTildes($nombre);

        return $tecnicas->first(fn (Tecnica $tecnica): bool => self::sinTildes($tecnica->nombre) === $buscado)
            ?? $tecnicas->firstWhere('clave', Tecnica::CLAVE_OTRA);
    }

    private static function sinTildes(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }
}
