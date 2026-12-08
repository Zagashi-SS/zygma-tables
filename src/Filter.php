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

    /** @var array<array-key, mixed>|Closure|null el mapa `valor => rótulo` o la lista de zygma-ui; ver `labels()` */
    private array|Closure|null $options = null;

    /** Lo resuelto del closure, para no consultar dos veces en el mismo render. */
    private ?array $resolved = null;

    private string $placeholder = '';

    /**
     * Si este filtro es LA faceta de la tabla, y por qué columna se cuenta.
     *
     * Una faceta es un filtro que además enseña cuántas filas hay detrás de
     * cada valor antes de elegirlo — la diferencia entre «filtrar por marca» y
     * «ver que de Nu hay 14 y de BBVA 3». Sólo puede haberla una: el rail que
     * la pinta es una columna de la pantalla, no una lista de listas.
     */
    private bool $faceta = false;

    private ?string $claveDeFaceta = null;

    /** Lo que acota un rango —«kg», «$»—, pintado dentro del campo. */
    private string $unidad = '';

    /** El salto de los campos de un rango. `null` deja el del navegador. */
    private float|int|string|null $paso = null;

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
     * Valen dos formas: el mapa `valor => rótulo` de siempre, o la lista de
     * zygma-ui, `[['value' => …, 'label' => …]]`, con grupos
     * `['label' => …, 'options' => [...]]` (LDT-114). Llegan al control tal
     * como se declararon, con sus iconos y sus grupos.
     *
     * @param  array<array-key, mixed>|Closure  $options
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
    /**
     * Marca este filtro como la faceta de la tabla.
     *
     * `$clave` es la columna de base de datos por la que se AGRUPA para contar,
     * y por defecto es el índice del filtro. Se pide aparte porque las dos cosas
     * coinciden sólo en el caso fácil: `Filter::make('Categoría', 'category')`
     * puede acotar por `category_id` mientras lo que se enseña sale de
     * `category.name`, y agrupar por el índice contaría por una columna que no
     * existe. Cuando difieren, el fallo es un error de SQL en tiempo de
     * ejecución, así que vale la pena escribirlo.
     */
    public function faceta(?string $clave = null): self
    {
        $this->faceta = true;
        $this->claveDeFaceta = $clave;

        return $this;
    }

    public function esFaceta(): bool
    {
        return $this->faceta;
    }

    /** La columna por la que se cuenta. */
    public function claveDeFaceta(): string
    {
        return $this->claveDeFaceta ?? $this->index;
    }

    /**
     * Un rango de dos extremos: `['min' => …, 'max' => …]`.
     *
     * Es el tercer control que el filtro sabe DESCRIBIR, y no una subclase con
     * su vista —la misma decisión de LDT-40—. El closure recibe el array ya
     * comprobado no vacío, pero **cada extremo puede faltar por separado**: «de
     * 100 en adelante» y «hasta 500» son medias respuestas legítimas, y la más
     * usada de las dos.
     *
     * `$unidad` se pinta dentro del campo —«kg», «$»— porque un rango sin unidad
     * obliga a adivinar qué se está acotando.
     */
    public function range(string $unidad = '', float|int|string|null $paso = null): self
    {
        $this->control = 'range';
        $this->unidad = $unidad;
        $this->paso = $paso;

        return $this;
    }

    public function unidad(): string
    {
        return $this->unidad;
    }

    public function paso(): float|int|string|null
    {
        return $this->paso;
    }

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
     * Las opciones tal como se declararon, resueltas una sola vez por instancia.
     *
     * @return array<array-key, mixed>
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

    /**
     * Las opciones como `valor => rótulo`, en cualquiera de las dos formas que
     * acepta `select()` (LDT-114).
     *
     * La chapa sólo necesita el rótulo de un valor, y el control por defecto
     * no pinta grupos ni iconos. Sin esto, una tabla que declaraba la lista de
     * zygma-ui enseñaba el uuid en la chapa en vez del nombre.
     *
     * Los grupos llegan a un solo nivel, que es lo que pinta `x-zygma-select`.
     *
     * @param  array<array-key, mixed>  $options
     * @return array<array-key, string>
     */
    public static function labels(array $options): array
    {
        $rotulos = [];

        foreach ($options as $clave => $opcion) {
            if (! is_array($opcion)) {
                $rotulos[$clave] = $opcion;

                continue;
            }

            foreach ($opcion['options'] ?? [$opcion] as $una) {
                $rotulos[$una['value']] = $una['label'];
            }
        }

        return $rotulos;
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
        if ($value === null || $value === '' || $value === []) {
            return true;
        }

        // Un rango llega como `['min' => …, 'max' => …]`, y con los dos extremos
        // sin poner NO es `[]` — es un array con dos cadenas vacías dentro. Sin
        // esto se aplicaría igual y el closure tendría que defenderse, que es
        // justo el `if` repetido que este método existe para quitar.
        //
        // Recursivo a propósito: vale para un rango, para un multiselect vacío
        // y para cualquier forma compuesta que venga después. Y el cero NO es
        // vacío: es un extremo de rango legítimo.
        if (is_array($value)) {
            foreach ($value as $parte) {
                if (! self::isEmpty($parte)) {
                    return false;
                }
            }

            return true;
        }

        return false;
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
