<?php

declare(strict_types=1);

namespace Zygma\Tables;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use LogicException;

/**
 * Un filtro declarado: cómo se llama, y qué le hace a la consulta.
 *
 * No hay un tipo por presentación. En rappasoft, añadir un `multiple` a un
 * select obliga a una subclase con su propia vista —así nacieron
 * `SearchableSelectFilter` y `SearchableMultiSelectFilter` en unimo, 43 líneas
 * cuya única diferencia real era ese atributo—. Aquí el control lo pinta la
 * vista y se enlaza por `wire:model`, así que el filtro sólo declara
 * comportamiento de consulta (LDT-1).
 *
 * El `index` nombra a la propiedad pública del componente siguiendo la
 * convención `filter*` que ya usa `HasTable`: `Filter::make('Rol', 'role')` lee
 * su valor de `$filterRole`, que es a lo que la vista apunta su `wire:model`.
 */
final class Filter
{
    private ?Closure $using = null;

    private function __construct(
        public readonly string $label,
        public readonly string $index,
    ) {}

    public static function make(string $label, ?string $index = null): self
    {
        return new self($label, $index ?? Str::snake($label));
    }

    /**
     * El comportamiento de consulta.
     *
     * El closure recibe la consulta y un valor que ya se sabe no vacío, y la
     * modifica en sitio: `fn (Builder $query, $value) => $query->where(...)`.
     */
    public function using(Closure $callback): self
    {
        $this->using = $callback;

        return $this;
    }

    /** La propiedad pública del componente de la que sale el valor. */
    public function property(): string
    {
        return 'filter'.Str::studly($this->index);
    }

    /**
     * Qué cuenta como «sin filtrar».
     *
     * Comparación estricta a propósito: con `empty()`, un `0` o un `false` se
     * leerían como vacíos y un filtro booleano de «inactivo» dejaría de
     * funcionar en silencio. Un select sin elegir manda `''`; uno múltiple sin
     * elegir manda `[]`.
     */
    public static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /**
     * Aplica el filtro, salvo que no haya nada que filtrar.
     *
     * El vacío se decide aquí y no dentro de cada closure: si no, los seis
     * filtros de una tabla empiezan por el mismo `if`.
     */
    public function apply(Builder $query, mixed $value): Builder
    {
        if (self::isEmpty($value)) {
            return $query;
        }

        if ($this->using === null) {
            // Sin comportamiento el filtro sería un control que no hace nada:
            // el usuario elige, la tabla no cambia y nadie ve un error. Mejor
            // reventar en desarrollo que fallar en silencio en producción.
            throw new LogicException("El filtro «{$this->index}» no declara ->using().");
        }

        ($this->using)($query, $value);

        return $query;
    }
}
