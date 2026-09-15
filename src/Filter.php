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
 * **Y desde LDT-40 puede DESCRIBIR su control, que no es lo mismo que tenerlo.**
 * `->select($opciones)` es un dato —«a esto le va un desplegable, y éstas son
 * sus opciones»—, no una subclase con su vista: sigue habiendo un solo tipo de
 * filtro, la vista sigue pudiendo pintar lo que quiera, y quien no describa
 * nada sigue funcionando igual. Existe porque una vista que no es una tabla
 * —una rejilla de tarjetas— no tiene dónde escribir a mano el `<select>` de
 * cada filtro, y sin esto cada consumidor lo reescribe.
 *
 * El `index` nombra a la propiedad pública del componente siguiendo la
 * convención `filter*` que ya usa `HasTable`: `Filter::make('Rol', 'role')` lee
 * su valor de `$filterRole`, que es a lo que la vista apunta su `wire:model`.
 */
final class Filter
{
    private ?Closure $using = null;

    /** 'select', 'toggle' o `null` cuando el filtro no describe su control. */
    private ?string $control = null;

    /** @var array<array-key, string>|Closure|null */
    private array|Closure|null $options = null;

    /** Lo resuelto del closure, para no consultar dos veces en el mismo render. */
    private ?array $resolved = null;

    private string $placeholder = '';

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

    /**
     * Le va un desplegable, y éstas son sus opciones.
     *
     * **Las opciones entran perezosas por una razón medida.** Casi siempre
     * salen de una consulta —las categorías, los roles, las sucursales— y
     * `filters()` se llama en cada render: pasando el array ya resuelto, esa
     * consulta se ejecuta al declarar el filtro, también en las tablas que
     * nunca abren el panel. Con un closure se ejecuta cuando alguien pregunta
     * por las opciones, que es al pintar el control.
     *
     * @param  array<array-key, string>|Closure  $options
     */
    public function select(array|Closure $options, string $placeholder = ''): self
    {
        $this->control = 'select';
        $this->options = $options;
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Le va un interruptor: puesto o sin poner, sin tercera opción.
     *
     * No es un select de dos valores. La diferencia está en lo que significa
     * vacío: un select con «Cualquiera» tiene tres estados y un interruptor
     * dos, así que apagarlo es dejar de filtrar y no filtrar por lo contrario.
     */
    public function toggle(): self
    {
        $this->control = 'toggle';

        return $this;
    }

    /** Qué control describe, o `null` si lo pinta la vista por su cuenta. */
    public function control(): ?string
    {
        return $this->control;
    }

    /**
     * Las opciones, resueltas una sola vez por instancia.
     *
     * @return array<array-key, string>
     */
    public function options(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $options = $this->options instanceof Closure
            ? ($this->options)()
            : ($this->options ?? []);

        return $this->resolved = $options;
    }

    /** El rótulo del «sin filtrar» del desplegable. */
    public function placeholder(): string
    {
        return $this->placeholder;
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
