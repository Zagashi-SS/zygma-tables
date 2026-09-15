<?php

declare(strict_types=1);

namespace Zygma\Tables;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Una columna declarada, en lugar de un array armado a mano en `render()`.
 *
 * El `index` es la clave con la que la vista reconoce la columna: nombra al
 * slot `@cell('{index}', $row)` y es lo que `x-zygma-table` escribe en
 * `$sort['column']` al ordenar. Por eso una columna que en la base de datos se
 * llama distinto declara su columna real —`sortable('otra')`,
 * `searchable('otra')`—: la vista sigue hablando del índice y la consulta
 * traduce.
 */
final class Column
{
    private bool $sortable = false;

    private ?string $sortUsing = null;

    private bool $searchable = false;

    private string|Closure|null $searchUsing = null;

    private bool $cell = false;

    private ?string $width = null;

    /** El icono del rótulo. Ver `icon()`. */
    private ?string $icon = null;

    private string $align = 'left';

    private ?Closure $hiddenIf = null;

    private bool $locked = false;

    private bool $resizable = true;

    private bool $exportable = true;

    private ?Closure $exportUsing = null;

    private string|Closure|null $summary = null;

    private ?string $summaryColumn = null;

    private bool $summaryGlobal = false;

    /** @var array{function: string, relation: string, column: string}|null */
    private ?array $aggregate = null;

    private bool $groupable = false;

    private ?string $groupKey = null;

    private ?string $groupLabel = null;

    private function __construct(
        public readonly string $label,
        public readonly string $index,
    ) {}

    public static function make(string $label, ?string $index = null): self
    {
        return new self($label, $index ?? Str::snake($label));
    }

    /**
     * La columna de botones de acción.
     *
     * No es ordenable porque no se declara `sortable()`, sin más: el motor no
     * trata `action` como un índice especial. (Con `x-ts-table` sí lo era, de
     * ahí que este comentario dijera otra cosa hasta LDT-8.)
     *
     * Los botones no salen de `data_get()`: los pinta siempre la vista, así que
     * viene con `cell()` puesto.
     *
     * El label es opcional porque la cabecera de acciones suele ir vacía, pero
     * se acepta: aquí las dos tablas la titulan, y sin este parámetro tenían que
     * escribir `Column::make(__('…'), 'action')->cell()` y saltarse el
     * constructor pensado justo para este caso.
     */
    public static function action(string $label = ''): self
    {
        return (new self($label, 'action'))->cell()->exportable(false);
    }

    /**
     * Fija la columna: se queda a la vista al desplazarse en horizontal.
     *
     * En una tabla ancha, al llegar al precio ya no se ve de qué producto es.
     * Fijar la columna que identifica la fila la mantiene delante mientras el
     * resto scrollea.
     *
     * Es el punto de partida, no la última palabra: el usuario fija y suelta
     * columnas desde el selector, y lo que decida manda y se recuerda — igual
     * que con el ancho.
     */
    public function pinned(bool $pinned = true): self
    {
        $this->pinned = $pinned;

        return $this;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function sortable(?string $column = null): self
    {
        $this->sortable = true;
        $this->sortUsing = $column;

        return $this;
    }

    /**
     * Marca la columna como buscable.
     *
     * Sin argumento busca contra su propio índice; con una cadena, contra otra
     * columna de la tabla. Con un closure la búsqueda la escribe el componente:
     * es la salida para relaciones y concatenaciones, que no caben en un
     * `orWhere` (LDT-2).
     *
     * El closure recibe la consulta ya agrupada, así que debe encadenar con
     * `orWhere*` para sumarse al OR de la búsqueda y no reemplazarlo.
     */
    public function searchable(string|Closure|null $column = null): self
    {
        $this->searchable = true;
        $this->searchUsing = $column;

        return $this;
    }

    /**
     * Permite agrupar la tabla por esta columna.
     *
     * `$key` es la columna de la tabla por la que se agrupa —la que hace las
     * filas contiguas y por la que se cuenta—, y `$label` de dónde sale el
     * rótulo del encabezado, con notación de punto. Sin argumentos, las dos
     * son el índice:
     *
     * ```php
     * Column::make('Banco', 'institution')->groupable('institution_id', 'institution.name')
     * ```
     *
     * Son dos y no una porque agrupar por el rótulo es agrupar por un texto:
     * dos instituciones que se llamen igual caerían en el mismo grupo, y una
     * que se renombre partiría el suyo en dos. La clave es la identidad; el
     * rótulo, cómo se lee.
     */
    public function groupable(?string $key = null, ?string $label = null): self
    {
        $this->groupable = true;
        $this->groupKey = $key ?? $this->index;
        $this->groupLabel = $label ?? $this->index;

        return $this;
    }

    public function isGroupable(): bool
    {
        return $this->groupable;
    }

    /** La columna por la que agrupa · nunca se llama sin `isGroupable()`. */
    public function groupKey(): string
    {
        return $this->groupKey ?? $this->index;
    }

    /** De dónde sale el rótulo del encabezado, con notación de punto. */
    public function groupLabel(): string
    {
        return $this->groupLabel ?? $this->index;
    }

    /**
     * Cuántos registros relacionados tiene la fila.
     *
     * Sin argumento la relación se deriva del índice —`accounts` busca
     * `accounts()`—; con argumento, el índice sigue siendo lo que lee la vista
     * y la relación puede llamarse distinto:
     *
     * ```php
     * Column::make('Cuentas', 'accounts')->counts('externalAccounts')->sortable()
     * ```
     *
     * De los 17 tipos de columna de rappasoft, `CountColumn`, `SumColumn`,
     * `AvgColumn` y su base `AggregateColumn` son cuatro subclases para esto
     * mismo. No son tipos de columna: son declaraciones de consulta, y por eso
     * aquí son un método (LDT-3).
     */
    public function counts(?string $relation = null): self
    {
        return $this->aggregates('count', $relation ?? Str::camel($this->index), '*');
    }

    /** La suma de una columna de la relación. Ver `counts()`. */
    public function sums(string $relation, string $column): self
    {
        return $this->aggregates('sum', $relation, $column);
    }

    /** El promedio de una columna de la relación. Ver `counts()`. */
    public function avgs(string $relation, string $column): self
    {
        return $this->aggregates('avg', $relation, $column);
    }

    /**
     * Declara el total de la columna: `->summarize('sum')`.
     *
     * `count`, `sum` y `avg` se resuelven contra la columna real —la misma que
     * usa `sortable()`—, y el trait los junta todos en una sola consulta: diez
     * columnas con total siguen costando una consulta, no diez.
     *
     * Con closure, la columna se calcula su propio total sobre la consulta ya
     * filtrada: `->summarize(fn (Builder $q) => $q->where('stock', 0)->count())`.
     * Ésa sí es una consulta aparte, y por eso el atajo por nombre existe.
     *
     * El total se calcula sobre **todo lo filtrado**, no sobre la página: la
     * pregunta que responde es «cuántos hay» y «cuánto suman», y un número que
     * cambia al pasar de página se lee como un error.
     *
     * Con `global: true` ignora los filtros y habla del conjunto entero. Sirve
     * para lo que no debe moverse al acotar —la cartera total frente a lo que
     * suman las diez facturas que estás mirando—, y obliga al componente a
     * pasar también su consulta sin filtrar.
     */
    public function summarize(string|Closure $using = 'count', ?string $column = null, bool $global = false): self
    {
        $this->summary = $using;
        $this->summaryColumn = $column;
        $this->summaryGlobal = $global;

        return $this;
    }

    /** Si el total ignora los filtros y habla de todo el conjunto. */
    public function summaryIsGlobal(): bool
    {
        return $this->summaryGlobal;
    }

    public function summaryUsing(): string|Closure|null
    {
        return $this->summary;
    }

    /** La columna real sobre la que agregar: la declarada, o la de ordenar. */
    public function summaryColumn(): string
    {
        return $this->summaryColumn ?? $this->sortColumn();
    }

    /**
     * Fija el ancho de la columna: `->width('9rem')`.
     *
     * Sin esto el navegador reparte según lo que contengan las filas visibles,
     * así que cada página se dimensiona distinta y las columnas se recolocan al
     * paginar o filtrar. Medido en Productos: la columna del nombre pasaba de
     * 230 a 281px sólo por cambiar de página.
     *
     * Basta con que una columna declare ancho para que la tabla entera pase a
     * `table-layout: fixed`; las que no lo declaran se reparten lo que sobra.
     * Por eso las tablas que no usan esto se comportan igual que antes.
     */
    /**
     * Si la columna declara ancho.
     *
     * Lo pregunta `togglePinnedColumn()`: fijar exige saber dónde acaba la
     * columna, y sin ancho declarado el motor no lo sabe.
     */
    public function hasWidth(): bool
    {
        return $this->width !== null;
    }

    public function width(string $width): self
    {
        $this->width = $width;

        return $this;
    }

    /**
     * La columna no se puede ocultar desde el selector.
     *
     * Sale en la lista igual —para que se vea que existe— pero con la casilla
     * fija: esconder la que identifica la fila deja una tabla que no se puede
     * leer, y esconder la de acciones, una que no se puede usar (LDT-12).
     *
     * El motor bloquea sola la primera columna y la de acciones. Esto es para
     * añadir otras: un importe, un estado, lo que ese módulo no puede perder.
     */
    public function locked(): self
    {
        $this->locked = true;

        return $this;
    }

    public function isLocked(): bool
    {
        return $this->locked || $this->index === 'action';
    }

    /**
     * Permite o impide que el usuario cambie su ancho arrastrando.
     *
     * `->resizable(false)` para las columnas cuyo ancho es una decisión de
     * diseño y no una preferencia: una de botones estrechada deja los botones
     * fuera de la vista, y no hay forma obvia de deshacerlo.
     *
     * La de acciones no se redimensiona nunca, sin declarar nada (LDT-17).
     */
    public function resizable(bool $resizable = true): self
    {
        $this->resizable = $resizable;

        return $this;
    }

    public function isResizable(): bool
    {
        return $this->resizable && $this->index !== 'action';
    }

    /**
     * Esconde la columna cuando el closure diga que sí.
     *
     * ```php
     * Column::make('Proveedor', 'supplier.name')
     *     ->hiddenIf(fn () => ! auth()->user()->can('ver todos los proveedores'))
     * ```
     *
     * Sigue **declarada**: `headers()` la entrega igual, marcada como oculta, y
     * eso es lo que permite que su bloque `@cell` siga en la vista sin quedar
     * huérfano. La alternativa —sacarla del array con `array_filter`— hacía que
     * LDT-9 no pudiera distinguir «no existe» de «hoy no se ve», y reventaba
     * (LDT-15).
     *
     * El closure corre en cada render: que sea barato y no consulte la base.
     */
    public function hiddenIf(Closure $condition): self
    {
        $this->hiddenIf = $condition;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->hiddenIf !== null && ($this->hiddenIf)();
    }

    /**
     * Alinea la columna entera: `->align('right')`.
     *
     * Alcanza a la cabecera, a las celdas y al total del pie, porque los tres
     * hablan de lo mismo. Los números van a la derecha para poder compararlos
     * de un vistazo —las unidades quedan en la misma vertical—, y eso no es
     * decisión de cada celda sino de la columna (LDT-14).
     *
     * Sin declarar nada, izquierda.
     */
    /**
     * Un icono delante del rótulo: `->icon('lucide-user')`.
     *
     * Es una declaración y no presentación, que es lo que le deja entrar al
     * núcleo: qué icono le toca a «Nombre» lo sabe quien declara la columna;
     * cómo se pinta —tamaño, color, si aparece también en el selector— lo
     * sigue decidiendo la vista.
     *
     * Va aquí y no dentro del `label` como HTML porque ese texto lo leen
     * además el selector de columnas, la chapa de orden y los `aria-label` de
     * fijar y redimensionar: un `<svg>` incrustado saldría escapado en los
     * tres, o peor, sin escapar.
     *
     * El nombre es del juego de iconos de la app anfitriona —aquí Lucide, por
     * `@svg`—, y el paquete no lo valida: no tiene forma de saber qué juego
     * hay instalado, y fallar por un nombre que sí existe sería peor que no
     * pintar nada.
     */
    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /** El icono declarado, si lo hay. Lo lee el encabezado de grupo (LDT-44). */
    public function iconName(): ?string
    {
        return $this->icon;
    }

    public function align(string $align): self
    {
        $this->align = $align;

        return $this;
    }

    /**
     * La celda la pinta la vista con `@cell('{index}', $row)`.
     *
     * Sin esto la tabla imprime `data_get($row, $index)` en texto plano. Con
     * esto, la vista está obligada a traer el bloque: hasta LDT-9, quitar la
     * columna y quitar el bloque daban el mismo silencio —una celda que no se
     * pinta y ningún aviso—, así que `columns()` no era la fuente de la verdad
     * de nada. Ahora lo es, y `x-zygma-table` lo hace cumplir en las dos
     * direcciones.
     */
    public function cell(): self
    {
        $this->cell = true;

        return $this;
    }

    /**
     * Si la columna sale en el archivo exportado.
     *
     * La de acciones nace en `false`: un botón no es un dato. El resto sí, y se
     * apaga a mano cuando la columna es puro adorno de pantalla.
     */
    public function exportable(bool $exportable = true): self
    {
        $this->exportable = $exportable;

        return $this;
    }

    /**
     * Qué texto escribe esta columna en el archivo.
     *
     * Existe porque `@cell` sólo sabe pintar HTML: una columna que en pantalla
     * es una insignia de color aquí tiene que ser una palabra. Sin esto, lo que
     * se exporta es el valor crudo —o nada, si el índice no existe en la fila.
     */
    public function exportUsing(Closure $using): self
    {
        $this->exportUsing = $using;

        return $this;
    }

    public function isExportable(): bool
    {
        return $this->exportable;
    }

    /** El valor de esta columna para una fila, ya en texto. */
    public function exportValue(Model $row): string
    {
        $valor = $this->exportUsing !== null
            ? ($this->exportUsing)($row)
            : data_get($row, $this->index);

        return match (true) {
            $valor === null => '',
            is_bool($valor) => $valor ? '1' : '0',
            $valor instanceof \DateTimeInterface => $valor->format('Y-m-d H:i'),
            default => (string) $valor,
        };
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /** Si la búsqueda de esta columna la escribe un closure del componente. */
    public function searchesWithClosure(): bool
    {
        return $this->searchUsing instanceof Closure;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function isCell(): bool
    {
        return $this->cell;
    }

    public function sortColumn(): string
    {
        return $this->sortUsing ?? $this->index;
    }

    public function searchColumn(): string
    {
        return is_string($this->searchUsing) ? $this->searchUsing : $this->index;
    }

    /**
     * Suma esta columna a la búsqueda.
     *
     * `$query` ya viene envuelto en el `where(function () {...})` que agrupa el
     * OR de todas las columnas buscables, por eso aquí sólo se encadena.
     */
    public function applySearch(Builder $query, string $term): void
    {
        if ($this->searchUsing instanceof Closure) {
            ($this->searchUsing)($query, $term);

            return;
        }

        // `orWhereLike` y no `orWhere(…, 'ilike', …)`: buscar "ana" tiene que
        // encontrar "Ana", pero el operador que consigue eso cambia según el
        // motor —`ilike` en PostgreSQL, `like` en MySQL y SQLite— y escribirlo
        // a mano ataba el paquete a Postgres. Laravel elige por nosotros según
        // la gramática de la conexión (LDT-7).
        $query->orWhereLike($this->searchColumn(), "%{$term}%");
    }

    /**
     * La relación que la columna necesita cargada, si su índice la nombra.
     *
     * `category.name` pide `category`; `company.city.name` pide `company.city`.
     * El último segmento es el atributo, todo lo anterior es el camino.
     *
     * Devuelve `null` cuando el índice no tiene puntos o cuando el modelo no
     * declara esa relación: un índice puede llevar punto sin ser una relación
     * —`data_get()` también entra en arrays— y encadenar un `with()` inventado
     * revienta al cargar (LDT-13).
     */
    public function eagerLoad(Model $model): ?string
    {
        if (! str_contains($this->index, '.')) {
            return null;
        }

        $segmentos = explode('.', $this->index);
        array_pop($segmentos);

        $relacion = $segmentos[0];

        return method_exists($model, $relacion) ? implode('.', $segmentos) : null;
    }

    /**
     * Encadena el agregado que la columna declaró, si declaró alguno.
     *
     * **El alias es siempre el índice**, y eso es lo que hace que no haya nada
     * más que configurar: `data_get($row, 'accounts')` encuentra el valor y
     * `sortable()` ordena por ese mismo nombre sin traducir nada. Dejar el
     * alias que genera Laravel —`external_accounts_count`— obligaría a la vista
     * y al orden a conocer una convención que no eligieron.
     */
    public function applyAggregate(Builder $query): void
    {
        if ($this->aggregate === null) {
            return;
        }

        $query->withAggregate(
            ["{$this->aggregate['relation']} as {$this->index}"],
            $this->aggregate['column'],
            $this->aggregate['function'],
        );
    }

    private function aggregates(string $function, string $relation, string $column): self
    {
        $this->aggregate = ['function' => $function, 'relation' => $relation, 'column' => $column];

        return $this;
    }

    /**
     * El shape que espera `x-zygma-table` en su prop `:headers`.
     *
     * Es un array plano a propósito: es el único contrato entre el motor y la
     * vista, así que cualquier librería de UI puede consumirlo.
     *
     * @return array{index: string, label: string, sortable: bool, cell: bool, width: string|null, summary: bool, align: string, hidden: bool, resizable: bool}
     */
    /** Cómo se enseñan las acciones: `reveal` o `menu`. Sólo aplica a `action`. */
    /** Si la columna se queda a la vista al desplazarse en horizontal. */
    private bool $pinned = false;

    public function toHeader(): array
    {
        return [
            'index' => $this->index,
            'label' => $this->label,
            'sortable' => $this->sortable,
            'cell' => $this->cell,
            'width' => $this->width,
            'icon' => $this->icon,
            // Sólo si lo declara, no el valor: el total lo calcula el trait y
            // llega a la vista por su propia prop. Aquí basta con que la tabla
            // sepa que esta columna espera uno.
            'summary' => $this->summary !== null,
            'align' => $this->align,
            'hidden' => $this->isHidden(),
            'resizable' => $this->isResizable(),
            'pinned' => $this->pinned,
            // Sólo la columna de acciones lo lleva: el header de una columna de
            // datos no tiene por qué hablar de acciones, y un test que compara
            // el array entero lo habría notado igual.
        ];
    }
}
