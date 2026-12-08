<?php

declare(strict_types=1);

namespace Zygma\Tables;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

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
    /** Los tipos de celda editable. Ver `editable()`. */
    private const EDITABLE_TYPES = ['text', 'number', 'select', 'checkbox', 'date'];

    private bool $sortable = false;

    private ?string $sortUsing = null;

    private bool $searchable = false;

    private string|Closure|null $searchUsing = null;

    private bool $cell = false;

    private ?string $width = null;

    /** El icono del rótulo. Ver `icon()`. */
    private ?string $icon = null;

    /** El grupo de columnas al que pertenece. Ver `columnGroup()`. */
    private ?string $columnGroup = null;

    /** Si su editor se abre al llegar a la celda. Ver `openOnArrival()`. */
    private bool $openOnArrival = false;

    private string $align = 'left';

    private ?Closure $hiddenIf = null;

    /** Si una fila deja editar esta columna. Ver `editableIf()`. */
    private ?Closure $editableIf = null;

    /** Si su valor es de todo el grupo de filas seguidas. Ver `sharedInRowGroup()`. */
    private bool $sharedInRowGroup = false;

    /** El título del editor de cada fila. Ver `editorContext()`. */
    private ?Closure $editorContext = null;

    /** Si es un texto de varias líneas. Ver `multiline()`. */
    private bool $multiline = false;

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

    /** Si la columna se queda a la vista al desplazarse en horizontal. */
    private bool $pinned = false;

    /**
     * Cómo se edita la celda, si se edita. Ver `editable()`.
     *
     * @var array{type: string, rules: array<int, mixed>, can: string|null, options: array<string|int, string>}|null
     */
    private ?array $editable = null;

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

    /**
     * El grupo de columnas al que pertenece, con su rótulo (LDT-90).
     *
     * Las columnas seguidas del mismo grupo comparten una celda en una banda
     * sobre los encabezados, y una línea más marcada separa un grupo de lo que
     * lo rodea, en la cabecera y en el cuerpo. Sin ningún grupo declarado, la
     * tabla no pinta la banda.
     *
     * ```php
     * Column::make('Nombre', 'name')->columnGroup('Contacto'),
     * Column::make('Alias', 'alias')->columnGroup('Contacto'),
     * Column::make('Banco', 'bank')->columnGroup('Cuenta'),
     * ```
     *
     * Es otra cosa que `groupable()`, que agrupa filas por un valor: esto
     * agrupa columnas, y sólo en la cabecera.
     */
    public function columnGroup(string $label): self
    {
        $this->columnGroup = $label;

        return $this;
    }

    /**
     * El editor se abre solo al llegar a la celda con Tab, Mayús+Tab o un clic
     * (LDT-93), como si se hubiera pulsado Enter: para un selector predictivo,
     * que toma el foco y despliega su lista al montarse.
     *
     * Con las flechas no: sólo activan. Abierto, ↑↓ moverían la lista y no la
     * fila, y quien recorre en vertical se quedaría atrapado. Tampoco al
     * cargar la página, ni al volver a la celda tras guardar con Enter o
     * deshacer con Escape. Escribir una letra la abre igual que siempre.
     */
    public function openOnArrival(): self
    {
        $this->openOnArrival = true;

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
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d H:i'),
            // Un atributo casteado a un enum respaldado no se deja convertir a
            // texto: se exporta su valor (LDT-109).
            $valor instanceof BackedEnum => (string) $valor->value,
            default => (string) $valor,
        };
    }

    /**
     * La celda se puede cambiar sin salir de la tabla (LDT-69).
     *
     * ```php
     * Column::make('Estado', 'status')->editable('select', 'required', can: 'editar contactos', options: [
     *     'activo' => 'Activo',
     *     'baja' => 'De baja',
     * ])
     * ```
     *
     * La columna sólo declara: quien guarda es `HasInlineEditing`, que el
     * componente tiene que usar. Sin `can`, edita cualquiera que vea la tabla.
     *
     * Sólo columnas propias de la fila. Una relación (`category.name`) no dice
     * qué guardar —¿el nombre de la categoría o a cuál apunta la fila?—, un
     * agregado no vive en ninguna columna y la de acciones no es un dato. Las
     * tres revientan aquí, al declararla, y no al primer intento de editar.
     *
     * `replace` es para las claves que no pueden viajar completas al navegador
     * —una CLABE, un celular— (LDT-70). El valor crudo no se pinta: la celda
     * enseña su `@cell`, que es la máscara y por eso pasa a ser obligatorio, y
     * el editor abre vacío, con la máscara de placeholder. Lo que se escribe
     * reemplaza el valor entero; corregir un dígito obliga a reescribirla.
     *
     * Un select sin `options` revienta, pero con `options: []` no: un catálogo
     * que sale de la base puede estar vacío —una instalación nueva, una prueba
     * que no lo siembra— y eso es un dato, no un error al declarar (LDT-75).
     * El select enseña entonces sólo «—» y no acepta ningún valor.
     *
     * Las opciones pueden ser de cada fila (LDT-105): un closure que recibe la
     * fila y devuelve las suyas, como el Producto que depende del Banco. Corre
     * por cada fila de la página, así que la app arma su catálogo una vez y el
     * closure sólo lo indexa.
     *
     * @param  string|array<int, mixed>  $rules  las de Laravel; las del tipo se añaden solas
     * @param  array<string|int, string>|Closure|null  $options  valor => rótulo, sólo para `select`; o un closure que recibe la fila y los devuelve
     */
    public function editable(string $type = 'text', string|array $rules = [], ?string $can = null, array|Closure|null $options = null, bool $replace = false): self
    {
        $motivo = match (true) {
            ! in_array($type, self::EDITABLE_TYPES, true) => "el tipo «{$type}» no existe; los que hay son ".implode(', ', self::EDITABLE_TYPES),
            $this->index === 'action' => 'la de acciones no es un dato',
            str_contains($this->index, '.') => 'nombra una relación, y no hay forma de saber qué guardar en ella',
            $this->aggregate !== null => 'es un agregado y no se guarda en ninguna columna',
            $type === 'select' && $options === null => 'un select necesita sus opciones, aunque sean `options: []`',
            $replace && ! in_array($type, ['text', 'number'], true) => "sólo se puede reemplazar lo que se escribe, y «{$type}» no se escribe",
            default => null,
        };

        if ($motivo !== null) {
            throw new LogicException("La columna «{$this->index}» no puede ser editable: {$motivo}.");
        }

        $this->editable = [
            'type' => $type,
            'rules' => is_string($rules) ? explode('|', $rules) : $rules,
            'can' => $can,
            'options' => $options ?? [],
            'replace' => $replace,
        ];

        // Sin `@cell`, la celda imprimiría `data_get()`: el valor crudo que
        // `replace` existe para no enviar.
        $this->cell = $this->cell || $replace;

        return $this;
    }

    public function isEditable(): bool
    {
        return $this->editable !== null;
    }

    /** El permiso del Gate que pide la edición, si pide alguno. */
    public function editPermission(): ?string
    {
        return $this->editable['can'] ?? null;
    }

    /**
     * Deja editar la columna sólo en las filas donde el closure diga que sí
     * (LDT-102).
     *
     * ```php
     * Column::make('Nombre', 'name')->editable('text', 'required')
     *     ->editableIf(fn (Contact $contacto): bool => $contacto->user_id === null)
     * ```
     *
     * Es `can:` por fila: el permiso decide si quien mira edita la columna, y
     * esto si esa fila se deja. Donde da falso, la celda es de sólo lectura
     * —se llega a ella, pero no se escribe— y `updateCell()` la rechaza aunque
     * llegue desde la consola. El closure corre por cada fila de la página, así
     * que, como el de `hiddenIf()`, que no consulte la base.
     */
    public function editableIf(Closure $condition): self
    {
        $this->editableIf = $condition;

        return $this;
    }

    /**
     * El valor es de todo el grupo de filas seguidas que arma la prop
     * `row-group` de la tabla (LDT-104), como el nombre de una persona con
     * varias cuentas: una sola celda combinada, con `rowspan`, abarca las filas
     * del grupo (LDT-106). El lector de pantalla la asocia a cada una, y el
     * teclado la cuenta como de cada una. En fichas, donde no hay `rowspan`,
     * cada ficha enseña su valor.
     */
    public function sharedInRowGroup(): self
    {
        $this->sharedInRowGroup = true;

        return $this;
    }

    /**
     * El contexto de lo que se edita en cada fila, para el editor propio que
     * lo enseñe (LDT-111): el título del panel grande del editor de textos
     * largos, como «Notas de Ana López». Cada celda lo lleva en
     * `contextoDeFila`, igual que sus opciones por fila (LDT-105).
     *
     * ```php
     * Column::make('Notas', 'notes')->editable('text', 'max:2000')->multiline()
     *     ->editorContext(fn (Contact $contacto): string => 'Notas de '.$contacto->name)
     * ```
     *
     * Corre por cada fila de la página: que no consulte la base.
     */
    public function editorContext(Closure $context): self
    {
        $this->editorContext = $context;

        return $this;
    }

    /**
     * Un texto de varias líneas, como unas notas (LDT-111). Sin editar, la
     * celda enseña sólo la primera línea, cortada con puntos suspensivos: sin
     * esto, un texto largo hacía crecer la fila. Si quieres marcar que hay
     * más, píntalo con `@cell`.
     */
    public function multiline(): self
    {
        $this->multiline = true;

        return $this;
    }

    /** Si su valor es de todo el grupo de filas, y se combina en una celda. */
    public function isSharedInRowGroup(): bool
    {
        return $this->sharedInRowGroup;
    }

    /** Si esa fila deja editar la columna. Sin `editableIf()`, todas. */
    public function isEditableFor(Model $row): bool
    {
        return $this->editableIf === null || (bool) ($this->editableIf)($row);
    }

    /** Si las opciones del select son de cada fila: un closure (LDT-105). */
    public function hasRowOptions(): bool
    {
        return ($this->editable['options'] ?? null) instanceof Closure;
    }

    /**
     * Las opciones de un select para esa fila: las de la columna, o las que
     * devuelva su closure (LDT-105). Sin fila, un closure no tiene a quién
     * preguntar y revienta: validar contra todas aceptaría lo que no vale ahí.
     *
     * @param  array<string|int, string>|Closure  $options
     * @return array<string|int, string>
     */
    public static function optionsFor(array|Closure $options, ?Model $row): array
    {
        if (is_array($options)) {
            return $options;
        }

        return $row !== null ? $options($row) : throw new LogicException('Las opciones de este select son por fila: hace falta la fila.');
    }

    /**
     * Lo que recibe el editor y con lo que se compara si cambió: texto, salvo
     * la casilla; la fecha, sin hora, que es lo que entiende el campo nativo;
     * y un enum respaldado, su valor, que es la clave de sus opciones (LDT-109).
     */
    public static function editorValue(string $type, mixed $raw): string|bool
    {
        return match (true) {
            $type === 'checkbox' => (bool) $raw,
            $raw instanceof DateTimeInterface => $raw->format('Y-m-d'),
            $raw instanceof BackedEnum => (string) $raw->value,
            default => $raw === null ? '' : (string) $raw,
        };
    }

    /**
     * Lo que se lee sin editar, cuando no hay `@cell`: el select enseña el
     * rótulo y no la clave, y la fecha, el formato del idioma (LDT-99). Lo que
     * no es una fecha ISO se enseña tal cual.
     *
     * Lo usan la celda editable y la de sólo lectura (LDT-102): sin compartirlo,
     * una misma columna enseñaba el rótulo en unas filas y la clave en otras.
     *
     * @param  array<string|int, string>  $options
     */
    public static function readText(string $type, string $value, array $options = []): string
    {
        return match (true) {
            $type === 'select' => (string) ($options[$value] ?? $value),
            $type === 'date' && Carbon::hasFormat($value, 'Y-m-d') => Carbon::createFromFormat('!Y-m-d', $value)->translatedFormat(__('zygma-tables::table.date_format')),
            default => $value,
        };
    }

    /**
     * Con qué se valida lo que llega: las reglas declaradas y las del tipo.
     *
     * Las del tipo van siempre porque el valor viene del cliente: una columna
     * numérica no puede aceptar «abc» porque alguien olvidó escribir
     * `numeric`, ni un select un valor que no está entre sus opciones. Las
     * declaradas deciden lo demás —`required`, `nullable`, `max:120`—.
     *
     * @param  Model|null  $row  la fila, para un select con opciones por fila (LDT-105)
     * @return array<int, mixed>
     */
    public function editRules(?Model $row = null): array
    {
        $delTipo = match ($this->editable['type'] ?? null) {
            'number' => ['numeric'],
            'checkbox' => ['boolean'],
            'date' => ['date'],
            // Sin fila, unas opciones por fila no tienen contra qué validar:
            // `updateCell()` vuelve a validar cuando la tiene (LDT-105).
            'select' => $this->hasRowOptions() && $row === null
                ? []
                : [Rule::in(array_keys(self::optionsFor($this->editable['options'], $row)))],
            default => [],
        };

        return [...$this->editable['rules'] ?? [], ...$delTipo];
    }

    /**
     * Hasta dónde deja escribir el editor, sacado de las reglas declaradas
     * (LDT-88): cuántos caracteres, qué teclado pide el móvil y si sólo
     * admite dígitos. No valida nada —eso lo hace `editRules()` al guardar—:
     * evita teclear de más y enterarse al confirmar.
     *
     * `digits:N` y `digits_between:a,b` limitan el largo y dejan sólo
     * dígitos; `max:N`, sólo en un texto, porque en un número es el valor y
     * no el largo. Con varias, gana la menor. Las reglas en objeto no se leen.
     *
     * @return array{maxlength: int|null, inputmode: string|null, digits: bool}
     */
    public function editLimits(): array
    {
        $tipo = $this->editable['type'] ?? null;
        $largos = [];
        $digitos = false;
        $entero = false;

        foreach ($this->editable['rules'] ?? [] as $regla) {
            if (! is_string($regla)) {
                continue;
            }

            [$nombre, $argumentos] = array_pad(explode(':', $regla, 2), 2, '');
            // `digits:18` y `digits_between:10,12`: el largo es el último.
            $ultimo = (int) last(explode(',', $argumentos));

            if ($nombre === 'digits' || $nombre === 'digits_between') {
                $largos[] = $ultimo;
                $digitos = true;
            } elseif ($nombre === 'max' && $tipo === 'text') {
                $largos[] = $ultimo;
            } elseif ($nombre === 'integer') {
                $entero = true;
            }
        }

        return [
            'maxlength' => $largos === [] ? null : min($largos),
            'inputmode' => match (true) {
                $digitos || $entero => 'numeric',
                $tipo === 'number' => 'decimal',
                default => null,
            },
            'digits' => $digitos,
        ];
    }

    /**
     * Lo que se pegó en la celda, leído como si se hubiera tecleado (LDT-113).
     *
     * Un select busca la opción por su rótulo, sin acentos ni mayúsculas, y
     * vacío es ninguna; la casilla entiende Sí y No, y vacío es No; una
     * columna de dígitos se queda con los dígitos, como al pegar en su campo
     * (LDT-88). Lo demás llega tal cual, y lo valida `editRules()`.
     *
     * Vive aquí y no en el navegador por las opciones de cada fila (LDT-118):
     * en un bloque pegado, el Producto se busca en el Banco que se acaba de
     * guardar en la misma fila, y el navegador sólo tiene las del anterior.
     *
     * @param  Model|null  $row  la fila, para un select con opciones por fila (LDT-105)
     *
     * @throws ValidationException si un select no tiene ese rótulo o la casilla no lo entiende
     */
    public function pastedValue(string $text, ?Model $row = null): string|bool|null
    {
        $tipo = $this->editable['type'] ?? null;
        $comparable = fn (string $texto): string => Str::of($texto)->ascii()->trim()->lower()->value();

        if ($tipo === 'select') {
            if (trim($text) === '') {
                return null;
            }

            $rotulos = array_map($comparable, self::optionsFor($this->editable['options'], $row));
            $clave = array_search($comparable($text), $rotulos, true);

            return $clave !== false
                ? (string) $clave
                : throw ValidationException::withMessages(['value' => __('zygma-tables::table.editor.paste_no_option', ['value' => trim($text), 'column' => $this->label])]);
        }

        if ($tipo === 'checkbox') {
            $casilla = [
                $comparable(__('zygma-tables::table.editor.yes')) => true,
                'si' => true,
                $comparable(__('zygma-tables::table.editor.no')) => false,
                '' => false,
            ];

            return $casilla[$comparable($text)]
                ?? throw ValidationException::withMessages(['value' => __('zygma-tables::table.editor.paste_not_boolean', ['value' => trim($text)])]);
        }

        return $this->editLimits()['digits'] ? preg_replace('/\D/', '', $text) : $text;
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
     *
     * `$prefijo` se quita antes de mirar: las columnas de una fila hija nombran
     * su bloque con `child.`, que no es una relación sino el espacio de nombres
     * de LDT-55. Así las hijas usan esta misma regla y no una copia (LDT-67).
     */
    public function eagerLoad(Model $model, string $prefijo = ''): ?string
    {
        $index = Str::chopStart($this->index, $prefijo);

        if (! str_contains($index, '.')) {
            return null;
        }

        $segmentos = explode('.', $index);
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
        // El mismo veto que en `editable()`, por si el agregado se declara después.
        if ($this->editable !== null) {
            throw new LogicException("La columna «{$this->index}» no puede ser editable: es un agregado y no se guarda en ninguna columna.");
        }

        $this->aggregate = ['function' => $function, 'relation' => $relation, 'column' => $column];

        return $this;
    }

    /**
     * El shape que espera `x-zygma-table` en su prop `:headers`.
     *
     * Es un array plano a propósito: es el único contrato entre el motor y la
     * vista, así que cualquier librería de UI puede consumirlo.
     *
     * @return array{index: string, label: string, sortable: bool, cell: bool, width: string|null, icon: string|null, summary: bool, align: string, hidden: bool, resizable: bool, pinned: bool, editable: string|null, replace: bool, options: array<string|int, string>}
     */
    public function toHeader(): array
    {
        return [
            'index' => $this->index,
            'label' => $this->label,
            'sortable' => $this->sortable,
            'cell' => $this->cell,
            'width' => $this->width,
            'icon' => $this->icon,
            'columnGroup' => $this->columnGroup,
            // Sólo si lo declara, no el valor: el total lo calcula el trait y
            // llega a la vista por su propia prop. Aquí basta con que la tabla
            // sepa que esta columna espera uno.
            'summary' => $this->summary !== null,
            'align' => $this->align,
            'hidden' => $this->isHidden(),
            'resizable' => $this->isResizable(),
            'pinned' => $this->pinned,
            'editable' => $this->editableFor(),
            // El tipo aunque quien mira no edite: con él, la celda de sólo
            // lectura enseña el rótulo y la fecha como la editable (LDT-102).
            'editType' => $this->editable['type'] ?? null,
            'editableIf' => $this->editableIf,
            'sharedInRowGroup' => $this->sharedInRowGroup,
            'editorContext' => $this->editorContext,
            'multiline' => $this->multiline,
            'replace' => $this->editable['replace'] ?? false,
            'options' => $this->editable['options'] ?? [],
            'limits' => $this->editLimits(),
            'openOnArrival' => $this->openOnArrival && $this->editable !== null,
        ];
    }

    /**
     * El tipo de editor que la vista ofrece, o `null` si no ofrece ninguno.
     *
     * Sin el permiso, `null`: la vista no debe abrir un editor que el servidor
     * va a rechazar con un 403 al confirmar (LDT-70). `updateCell()` lo vuelve
     * a comprobar igual, porque esto sólo decide qué se pinta.
     */
    private function editableFor(): ?string
    {
        if ($this->editable === null) {
            return null;
        }

        $permiso = $this->editable['can'];

        return $permiso === null || Gate::allows($permiso) ? $this->editable['type'] : null;
    }
}
