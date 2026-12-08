<?php

declare(strict_types=1);

namespace Zygma\Tables\Concerns;

use Closure;
use Zygma\Tables\Column;
use Zygma\Tables\Filter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\WithPagination;
use LogicException;

/**
 * Declara una tabla con columnas, en vez de armar `$headers` a mano y repetir
 * un `updatingX()` por cada filtro.
 *
 * El componente aporta `columns()`, su consulta base y —si las tiene—
 * `filters()`; el trait se encarga de la búsqueda, los filtros, el orden, el
 * tamaño de página y de volver a la página 1 cuando cambia algo que altera el
 * resultado.
 *
 * Convención de filtros: toda propiedad pública que empieza con `filter` es un
 * filtro. Con eso `clearFilters()`, el reseteo de página y la lectura del valor
 * en `applyFilters()` funcionan sin configurar nada por tabla.
 *
 * Trae `WithPagination` puesto: el trait llama a `resetPage()` desde
 * `updating()` y `clearFilters()`, así que sin él la tabla no fallaba al
 * arrancar sino la primera vez que alguien buscaba. Un requisito que sólo se
 * manifiesta al usarla no es un requisito, es una trampa.
 *
 * Es el único `use` de Livewire en todo el núcleo, y entra porque Livewire está
 * en el contrato del paquete —Laravel + PHP + Livewire, nada más—.
 */
trait HasTable
{
    use WithPagination;

    public string $search = '';

    public int $quantity = 25;

    /**
     * El techo de filas por página, y la única aduana que tiene `$quantity`.
     *
     * `$quantity` va enlazada con `wire:model` al selector del pie, así que no
     * puede cerrarse con `#[Locked]` como las preferencias: llega del navegador
     * por diseño. Y sin techo, un `$set('quantity', 1000000)` desde el payload
     * pide un millón de filas a la base y las hidrata a modelos — un servidor
     * caído con un clic, sin necesidad de permiso ninguno (LDT-28).
     *
     * Cien es lo que ofrece el selector del pie. Se sobrescribe donde de verdad
     * haga falta más, que es la misma forma —y por la misma razón— que
     * `minSearchLength()`: método y no propiedad, porque PHP no deja redeclarar
     * la de un trait con otro valor.
     */
    /**
     * Qué ajustes de vista se le ofrecen al usuario en esta tabla.
     *
     * Los cinco por defecto, para que ninguna tabla existente cambie:
     *
     *   hide    esconder columnas desde el selector
     *   pin     fijar columnas al desplazarse en horizontal
     *   move    moverlas de sitio, arrastrando o con `Alt+←/→`
     *   resize  estirarlas por el mango de la cabecera
     *   pinRow  fijar una fila arriba (sólo con `HasPinnedRow`)
     *
     * Existe porque hasta LDT-36 tres de esas cinco colgaban de `width()`: el
     * mango y el chinche sólo aparecen en tablas con anchos declarados, así
     * que la única forma de quitarlos era renunciar a los anchos. Una decisión
     * de maquetación arrastraba dos de interacción, y un producto que quiere
     * columnas estables sin dejar que las toquen no tenía salida.
     *
     * Apagar uno no es sólo dejar de pintar el control: los métodos que
     * escriben la preferencia rechazan la llamada, porque las cinco
     * propiedades son públicas y llegan del payload aunque ninguna vista las
     * enlace. El botón se quita, la puerta también (LDT-28).
     *
     * @return array<int, string>
     */
    protected function viewSettings(): array
    {
        return ['hide', 'pin', 'move', 'resize', 'pinRow'];
    }

    /** Si esta tabla ofrece un ajuste. La vista y los métodos preguntan aquí. */
    public function allowsViewSetting(string $ajuste): bool
    {
        return in_array($ajuste, $this->viewSettings(), true);
    }

    protected function maxQuantity(): int
    {
        return 100;
    }

    /**
     * Acota lo que llega del selector, en vez de confiar en sus opciones.
     *
     * El suelo es 1 y no 0: `paginate(0)` en Laravel significa «todas», así que
     * el valor que parece más inofensivo es justo el que trae la tabla entera.
     */
    public function updatedQuantity(): void
    {
        $this->quantity = max(1, min($this->maxQuantity(), $this->quantity));
    }

    /**
     * Por qué columnas se ordena, en orden de prioridad.
     *
     * Una lista y no un solo criterio: «por categoría, y dentro de cada una por
     * precio» es un caso corriente que con un criterio obliga a mirar dos veces
     * (LDT-11).
     *
     * Hacia dentro esto es **siempre** una lista. Lo que acepta las dos formas
     * es `normalizarSort()`, y sólo en el borde donde importa: `defaultSort()`,
     * que lo escribe quien monta la tabla. Dejar viva la forma vieja aquí
     * obligaría a cada lector a preguntar de qué forma es hoy.
     *
     * @var array<int, array{column: string, direction: string}>
     */
    public array $sort = [];

    /**
     * Cuántos criterios se admiten a la vez.
     *
     * Tres cubre todo lo que aparece en las 53 tablas de producción que
     * originaron este diseño, y mantiene la cabecera legible: a partir de ahí
     * los numeritos de prioridad compiten con el título de la columna.
     */
    private const MAX_SORT = 3;

    /**
     * Índices de las columnas que el usuario ha escondido desde el selector.
     *
     * Se recuerda en la sesión, y la clave la deriva Livewire del nombre del
     * componente más el de la propiedad. Eso es lo que hace innecesario el
     * `setTableName()` de rappasoft: la identidad que allí había que escribir a
     * mano —y que con su default compartido hacía que dos tablas se pisaran—
     * aquí la da la clase (LDT-18).
     *
     * Se recuerda esto y no el orden ni los filtros: esconder una columna es
     * decir cómo quieres ver la tabla, y rehacerlo en cada visita cansa.
     * Filtrar es una pregunta sobre los datos de ahora, y encontrar un módulo
     * filtrado sin acordarse de por qué es peor que volver a filtrar.
     *
     * Va cerrada con `#[Locked]`, como las tres preferencias que la siguen y
     * como `$searchIn`: ninguna se enlaza con `wire:model`, todas se escriben
     * desde métodos que ya comprueban el índice contra `columns()`. Sin el
     * candado esas comprobaciones eran salteables —un `$set('hiddenColumns',
     * ['action'])` escondía la columna que `toggleColumn()` protege— y la
     * basura que colara se quedaba en la sesión hasta «restablecer vista»
     * (LDT-28). Con él, Livewire rechaza la escritura del cliente de plano, y
     * el guardia del método deja de ser la única defensa.
     *
     * @var array<int, string>
     */
    #[Locked]
    #[Session]
    public array $hiddenColumns = [];

    /**
     * El índice de la columna por la que se agrupa, o cadena vacía.
     *
     * Es preferencia de quien mira, como esconder o fijar columnas, así que
     * sobrevive a la recarga. A diferencia de ellas NO va con `#[Locked]`:
     * esas se escriben desde métodos que validan, y ésta se enlaza con
     * `wire:model` desde el selector, así que el cliente tiene que poder
     * escribirla. Su aduana es `activeGroup()`, que la contrasta con las
     * columnas que declaran `groupable()` (LDT-28).
     */
    #[Session]
    public string $groupBy = '';

    /**
     * Anchos que el usuario ha ajustado arrastrando, en píxeles.
     *
     * El ancho de fábrica lo pone `Column::width()`; esto lo sustituye cuando
     * alguien lo mueve, y se recuerda por el mismo camino que las columnas
     * ocultas (LDT-17, LDT-18).
     *
     * @var array<string, int>
     */
    #[Locked]
    #[Session]
    public array $columnWidths = [];

    /**
     * Las columnas que el usuario ha fijado o soltado.
     *
     * Se recuerda entre visitas, como las ocultas y los anchos: fijar una
     * columna es decir cómo quieres ver la tabla, no una pregunta sobre los
     * datos de ahora — que es la línea con la que este motor decide qué guarda.
     *
     * Guarda la decisión y no la lista de fijadas: `['sku' => true]` significa
     * «el usuario la fijó», y `['sku' => false]`, «la soltó aunque el código la
     * declarara». Sin esa distinción, soltar una columna declarada `pinned()`
     * sería indistinguible de no haberla tocado, y volvería sola al recargar.
     *
     * @var array<string, bool>
     */
    #[Locked]
    #[Session]
    public array $pinnedColumns = [];

    /**
     * El orden en que el usuario ha dejado las columnas.
     *
     * Se recuerda por el mismo motivo que las ocultas, los anchos y las
     * fijadas: mover una columna de sitio es decir cómo quieres ver la tabla,
     * no una pregunta sobre los datos de ahora (LDT-26).
     *
     * Guarda el orden resultante, no los movimientos, y se aplica de forma
     * tolerante: un índice que ya no existe se ignora solo, y una columna que
     * el código añada después —y que por tanto no está en la lista— cae al
     * final. Así una lista guardada hace meses nunca deja la tabla en un estado
     * que `columns()` no reconozca.
     *
     * @var array<int, string>
     */
    #[Locked]
    #[Session]
    public array $columnOrder = [];

    /** @return array<int, Column> */
    abstract protected function columns(): array;

    /** @return array{column: string, direction: string} */
    abstract protected function defaultSort(): array;

    /**
     * Los filtros de la tabla. Sin filtros no hay nada que declarar.
     *
     * @return array<int, Filter>
     */
    protected function filters(): array
    {
        return [];
    }

    public function mountHasTable(): void
    {
        $this->searchIn = array_column($this->searchScopeOptions(), 'index');

        $this->sort = $this->normalizarSort($this->defaultSort());
    }

    /**
     * El nombre con el que esta tabla pagina en la URL.
     *
     * Livewire indexa la paginación por `$pageName` con default `'page'` para
     * todos, así que dos tablas en la misma pantalla comparten el parámetro:
     * paginar una movía la otra, y el enlace que compartías llevaba la página
     * de la que no era (LDT-23).
     *
     * El nombre lo deriva la clase y no lo escribe nadie, que es la misma
     * decisión que se tomó al descartar el `setTableName()` de rappasoft: su
     * default compartido —`'table'` para todas— era el origen del problema, no
     * la persistencia en sí. `ProductosTable` pagina en `?productos-page=`.
     *
     * Sobrescríbelo sólo si montas **dos instancias de la misma clase** en una
     * pantalla, que es el único caso que el nombre de la clase no distingue.
     */
    public function pageName(): string
    {
        $clase = class_basename($this);

        // La convención de la casa es `{Plural}Table`, y de ahí sale el nombre.
        // Pero un proyecto que llame `Index` a todas sus tablas —la regla vieja
        // del boilerplate, `App\Livewire\App\{Dominio}\{Modulo}\Index`—
        // obtendría `index-page` en todas: el choque de LDT-23 otra vez, ahora
        // por construcción y en cada pantalla con dos tablas. Cuando la clase no
        // nombra el módulo, lo nombra su carpeta.
        $nombre = $clase === 'Index'
            ? class_basename(Str::beforeLast(static::class, '\\'))
            : Str::beforeLast($clase, 'Table');

        return Str::kebab($nombre).'-page';
    }

    /**
     * Pagina la consulta con el tamaño y el nombre de página de esta tabla.
     *
     * Existe para que el nombre no haya que repetirlo en cada `render()`.
     * `paginate($this->quantity)` sin más compila, se ve bien y pagina contra
     * `?page=` —o sea, deshace el arreglo sin que nada falle— y eso es
     * exactamente la clase de requisito que este trait evita: uno que sólo se
     * manifiesta al montar la segunda tabla (LDT-23).
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public function paginateTable(Builder $query): LengthAwarePaginator
    {
        $pagina = $query->paginate($this->quantity, pageName: $this->pageName());

        // Y las hijas de las filas abiertas, si el componente las tiene
        // (LDT-55). Va aquí y no en la vista porque son UNA consulta para toda
        // la página: pedirlas al pintar cada fila serían N.
        //
        // `method_exists` y no una interfaz, por lo mismo que `clearSelection()`
        // en `resultSetChanged()`: el núcleo no sabe que el trait existe, y una tabla
        // sin él no ejecuta esta línea.
        if (method_exists($this, 'loadChildRows')) {
            $this->loadChildRows($pagina->getCollection());
        }

        return $pagina;
    }

    /**
     * Un solo hook en lugar de un `updatingX()` por propiedad.
     *
     * Quedarte en la página 7 después de filtrar a dos páginas de resultados
     * muestra una tabla vacía sin decir por qué, así que cualquier cambio que
     * altere el conjunto devuelve a la página 1.
     */
    public function updating(string $property, mixed $value): void
    {
        if ($this->changesResultSet($property)) {
            $this->resultSetChanged();
        }
    }

    /**
     * Lo que pasa cuando cambia el conjunto: vuelve a la página 1, suelta la
     * selección y cierra las filas desplegadas.
     *
     * Lo llama `updating()` para lo que llega del navegador, y cada método que
     * cambia el conjunto desde el servidor —quitar un filtro, cambiar dónde se
     * busca—, que no pasan por ese hook: con «todas las que coinciden», quitar
     * el filtro dejaba viva la selección, y exportar salía sobre la tabla
     * entera (LDT-136). Protegido y no público, para que el navegador no pueda
     * llamarlo; la app sí, desde su propio cambio de conjunto, como el universo
     * de `HasSoftDeletes`.
     */
    protected function resultSetChanged(): void
    {
        $this->resetPage($this->pageName());

        // Y si el componente selecciona filas, la selección se cae con ellas:
        // «todas las que coinciden» significaría otro conjunto con otros
        // filtros, y una acción masiva no debe cambiar de alcance sola (LDT-4).
        if (method_exists($this, 'clearSelection')) {
            $this->clearSelection();
        }

        // Y las filas desplegadas se cierran, con sus hijas soltadas: al
        // filtrar, una abierta puede dejar de existir y se quedarían filas
        // hijas colgando de un padre que ya no se ve (LDT-55).
        if (method_exists($this, 'resetChildRows')) {
            $this->resetChildRows();
        }
    }

    /**
     * Un filtro que llega en `null` vuelve a su valor por defecto (LDT-100).
     *
     * Es lo que deja un select de la app al limpiarlo, como `<x-zygma-select>`.
     * En una propiedad `string`, Livewire no puede guardar el `null` y la
     * deja sin inicializar, y el siguiente render revienta al leerla. Y
     * limpiar quiere decir lo mismo que `clearFilter()`: lo que la clase
     * declara, que puede ser «activo» y no «sin filtrar».
     *
     * Con el nombre del trait y no como `updated()`, para que un `updated()`
     * del componente no lo tape.
     */
    public function updatedHasTable(string $property, mixed $value): void
    {
        if ($value === null && str_starts_with($property, 'filter') && property_exists($this, $property)) {
            $this->reset($property);
        }
    }

    /**
     * Los filtros, para que la vista los pinte sin declararlos otra vez.
     *
     * `filters()` es `protected` porque declararlos es cosa del componente,
     * pero LEERLOS es cosa de la vista: sin esto, cada piel escribe a mano un
     * `<x-ui.table.filter-select>` por filtro, con su rótulo y sus opciones
     * repetidos — y una vista que no es una tabla no tiene dónde escribirlos
     * (LDT-40).
     *
     * @return array<int, Filter>
     */
    public function tableFilters(): array
    {
        return $this->filters();
    }

    public function clearFilters(): void
    {
        $this->reset($this->filterProperties());
        $this->resultSetChanged();
    }

    /**
     * Devuelve un filtro a su valor por defecto.
     *
     * `reset()` restaura lo que la propiedad declara en la clase, que no
     * siempre es la cadena vacía: un filtro que nace en «activo» vuelve a
     * «activo», no a «sin filtrar». Vaciarlo a mano habría dejado la tabla en
     * un estado que el componente nunca eligió.
     *
     * El nombre llega del navegador, así que se comprueba contra la lista de
     * filtros: sin eso, un `reset()` con cualquier nombre alcanzaría a
     * cualquier propiedad pública del componente.
     */
    public function clearFilter(string $property): void
    {
        if (! in_array($property, $this->filterProperties(), true)) {
            return;
        }

        $this->reset($property);
        $this->resultSetChanged();
    }

    /**
     * Los filtros con valor, descritos para pintarlos como chapas y quitarlos
     * de uno en uno.
     *
     * La vista los escribía a mano —`if ($filterActive !== '') { ... }` por
     * filtro y por piel—, y eso repite lo que el filtro ya declara:
     * `Filter::make('Marca', 'brand')` trae su etiqueta, el nombre de su
     * propiedad y su control. Lo único que la vista sabía y el motor no era
     * cómo se lee un id, y eso lo contestan las opciones del propio filtro.
     *
     * Devuelve `property` y no un closure ni un índice: es lo que
     * `clearFilter()` acepta, y así la vista no traduce nada.
     *
     * @return list<array{label: string, value: string, property: string}>
     */
    public function activeFilterChips(): array
    {
        $chapas = [];

        foreach ($this->filters() as $filtro) {
            $propiedad = $filtro->property();

            // Un filtro puede declararse sin propiedad pública que lo respalde
            // —una faceta que el componente resuelve por su cuenta—, y pedirle
            // el valor a lo que no existe es un error, no una chapa vacía.
            if (! property_exists($this, $propiedad)) {
                continue;
            }

            $valor = $this->{$propiedad};

            if (Filter::isEmpty($valor)) {
                continue;
            }

            $chapas[] = [
                'label' => $filtro->label,
                'value' => $this->describeFilterValue($filtro, $valor),
                'property' => $propiedad,
            ];
        }

        return $chapas;
    }

    /**
     * El valor de un filtro, tal como se lee en su chapa.
     *
     * Un rango no se lee como un array y un id no se lee como un número: la
     * chapa enseña lo que el usuario eligió, no lo que la consulta usa. De ahí
     * que el rango se diga en palabras cuando le falta un extremo — «desde 100»
     * es una media respuesta legítima, y la más usada.
     */
    protected function describeFilterValue(Filter $filtro, mixed $valor): string
    {
        if ($filtro->control() === 'range' && is_array($valor)) {
            $unidad = $filtro->unidad() === '' ? '' : ' '.$filtro->unidad();
            $min = trim((string) ($valor['min'] ?? ''));
            $max = trim((string) ($valor['max'] ?? ''));

            return match (true) {
                $min !== '' && $max !== '' => __('zygma-tables::table.chips.range', ['min' => $min.$unidad, 'max' => $max.$unidad]),
                $min !== '' => __('zygma-tables::table.chips.from', ['min' => $min.$unidad]),
                default => __('zygma-tables::table.chips.to', ['max' => $max.$unidad]),
            };
        }

        $opciones = Filter::labels($filtro->options());

        // Un multiselect enseña los suyos en una sola chapa: son un filtro, y
        // quitarlos de uno en uno es lo que hace el propio control.
        if (is_array($valor)) {
            return implode(', ', array_map(
                fn (mixed $uno): string => (string) ($opciones[$uno] ?? $uno),
                $valor,
            ));
        }

        return (string) ($opciones[$valor] ?? $valor);
    }

    /**
     * Cuántos filtros tienen valor ahora mismo.
     *
     * Existe para que la vista no los cuente a mano. Un
     * `@php $activos = (int) (bool) $filterEmail; @endphp` deja de ser cierto el
     * día que se añade el segundo filtro y nadie toca esa línea.
     */
    public function activeFilterCount(): int
    {
        return count(array_filter(
            array_map(fn (string $property): mixed => $this->{$property}, $this->filterProperties()),
            fn (mixed $value): bool => ! Filter::isEmpty($value),
        ));
    }

    /**
     * Las acciones que reemplazan las filas, para el `wire:target` de la vista.
     *
     * El atenuado de carga existe para tapar el cambio de las veinticinco filas
     * al paginar o filtrar. Sin acotar se dispara con **cualquier** petición del
     * componente, marcar una casilla incluida, y ahí no cambia ninguna fila: lo
     * único que se ve es la tabla bajando al 60% y volviendo, o sea un parpadeo
     * justo donde el atenuado venía a evitarlo (LDT-21).
     *
     * La lista sale de los filtros declarados y no de una enumeración a mano
     * porque a mano se pudre en cuanto alguien añade el filtro siguiente —el
     * mismo motivo que `activeFilterCount()`—. Lo que el motor no puede saber
     * va en `$extra`: `$status` es de `HasSoftDeletes`, no de aquí.
     *
     * @return string nombres separados por coma, que es lo que espera `wire:target`
     */
    public function tableLoadingTarget(string ...$extra): string
    {
        return implode(',', [
            'search',
            'quantity',
            // Los dos: `sortBy()` es como ordena la cabecera desde LDT-11, y
            // `sort` sigue siendo alcanzable con `$set` desde la chapa de orden.
            'sortBy',
            'sort',
            // Los tres nombres con los que Livewire pagina.
            'gotoPage',
            'nextPage',
            'previousPage',
            ...$this->filterProperties(),
            ...$extra,
        ]);
    }

    /**
     * Los totales de las columnas que los declaren, sobre la consulta filtrada.
     *
     * Se llama con el builder **antes** de paginar: el total responde a
     * «cuántos hay» y «cuánto suman» en todo lo que cumple los filtros, no en
     * las veinticinco filas que se están viendo.
     *
     * Los agregados por nombre viajan juntos en una sola consulta —diez
     * columnas con total cuestan una consulta, no diez—; los closures se
     * ejecutan aparte, que para eso los pide quien los escribe.
     *
     * @return array<string, mixed> índice de columna => valor
     */
    public function summarize(Builder $query, ?Builder $global = null): array
    {
        $totales = [];

        foreach ([false, true] as $esGlobal) {
            $consulta = $esGlobal ? $global : $query;
            $columnas = array_filter(
                $this->columns(),
                fn (Column $column): bool => $column->summaryUsing() !== null
                    && $column->summaryIsGlobal() === $esGlobal,
            );

            if ($columnas === []) {
                continue;
            }

            if ($consulta === null) {
                // Sin la consulta sin filtrar no hay total global posible, y
                // devolver el filtrado en su lugar sería mentir con un número.
                throw new LogicException(
                    'Las columnas «'.implode('», «', array_map(fn (Column $c): string => $c->index, $columnas)).
                    '» declaran un total global y `summarize()` no recibió la consulta sin filtrar como segundo argumento.'
                );
            }

            $totales += $this->aggregateSummaries($columnas, $consulta);
        }

        return $totales;
    }

    /**
     * Resuelve un grupo de columnas contra una consulta.
     *
     * @param  array<int, Column>  $columnas
     * @return array<string, mixed>
     */
    private function aggregateSummaries(array $columnas, Builder $query): array
    {
        $agregados = [];
        $propios = [];

        foreach ($columnas as $column) {
            $using = $column->summaryUsing();

            if ($using instanceof Closure) {
                $propios[$column->index] = $using;

                continue;
            }

            // El alias lleva prefijo para no chocar con una columna que se
            // llame igual que su índice al leer la fila del resultado.
            $agregados[] = match ($using) {
                'count' => "count(*) as summary_{$column->index}",
                default => "{$using}({$column->summaryColumn()}) as summary_{$column->index}",
            };
        }

        $totales = [];

        if ($agregados !== []) {
            $resumen = clone $query;

            // Las columnas se reemplazan, no se añaden: sumar los agregados al
            // `select('products.*')` de la consulta base hace que Postgres pida
            // un `GROUP BY` por cada columna. Y fuera el orden, que aquí no
            // pinta nada y estorba si ordena por algo que ya no se selecciona.
            $resumen->getQuery()->columns = null;

            $fila = $resumen->reorder()->selectRaw(implode(', ', $agregados))->first();

            // `getAttributes()` y no `isset()`: el modelo declara casts y
            // accessors, y un `isset` sobre un atributo que no le pertenece
            // pasa por ahí. El array crudo del resultado no miente.
            $atributos = $fila?->getAttributes() ?? [];

            foreach ($columnas as $column) {
                $alias = "summary_{$column->index}";

                if (array_key_exists($alias, $atributos)) {
                    $totales[$column->index] = $atributos[$alias];
                }
            }
        }

        foreach ($propios as $index => $closure) {
            $totales[$index] = $closure(clone $query);
        }

        return $totales;
    }

    /**
     * Las cabeceras, con la visibilidad ya resuelta.
     *
     * Una columna puede esconderse por dos motivos —lo dice su `hiddenIf()` o
     * lo pidió el usuario en el selector— y a la tabla le da igual cuál: sólo
     * necesita saber si se dibuja. Lo que no se pierde es la declaración, que
     * es lo que mantiene válidos los bloques `@cell` (LDT-15).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function headers(): array
    {
        $columnas = $this->ordenarColumnas($this->columns());

        // La que identifica la fila es la primera que **no** es la de acciones:
        // lo que hace legible una fila es su nombre o su código, no sus botones.
        $primera = null;
        foreach ($columnas as $column) {
            if ($column->index !== 'action') {
                $primera = $column->index;
                break;
            }
        }

        $cadena = $this->activeSort();

        $cabeceras = array_map(function (Column $column) use ($primera, $cadena): array {
            $header = $column->toHeader();

            // La columna que identifica la fila: sin ella la tabla deja de
            // poder leerse, así que se bloquea aunque nadie lo declare.
            $header['locked'] = $column->isLocked() || $column->index === $primera;

            // El ancho declarado es a la vez el punto de partida y el suelo:
            // una columna se puede ensanchar, pero no estrechar por debajo de
            // lo que el código dice que necesita para poder leerse.
            //
            // El suelo lo aplica `max()` de CSS y no una cuenta aquí porque lo
            // declarado viene en `rem` y lo arrastrado en píxeles: convertir
            // exigiría saber cuánto mide la raíz, y eso sólo lo sabe el
            // navegador. De paso corrige solo los anchos guardados antes de que
            // existiera el suelo, sin migrar nada.
            $header['minWidth'] = $header['width'];

            if (isset($this->columnWidths[$column->index])) {
                $arrastrado = $this->columnWidths[$column->index].'px';

                // Sin ancho declarado no hay suelo contra el que comparar: esa
                // columna la mide el navegador al pintar, que es la misma razón
                // por la que tampoco se puede fijar.
                $header['width'] = empty($header['minWidth'])
                    ? $arrastrado
                    : 'max('.$header['minWidth'].', '.$arrastrado.')';
            }

            $header['hidden'] = $header['hidden']
                || (! $header['locked'] && in_array($column->index, $this->hiddenColumns, true));

            // Lo que el usuario decidió manda sobre lo declarado.
            $header['pinned'] = $this->pinnedColumns[$column->index] ?? $header['pinned'];

            // Por dónde ordena la tabla, según la cadena que la consulta aplica
            // de verdad. La prioridad sólo cuando hay cadena: con un criterio,
            // un «1» junto a la flecha no informa y compite con el título.
            $header['sortDirection'] = null;
            $header['sortPriority'] = null;

            foreach ($cadena as $posicion => $criterio) {
                if ($criterio['column'] === $column->index) {
                    $header['sortDirection'] = $criterio['direction'];
                    $header['sortPriority'] = count($cadena) > 1 ? $posicion + 1 : null;

                    break;
                }
            }

            return $header;
        }, $columnas);

        return $this->calcularDesplazamientos($cabeceras);
    }

    /**
     * Dónde se queda cada columna fijada al desplazarse.
     *
     * La segunda fijada arranca donde acaba la primera, así que su
     * desplazamiento es la suma de los anchos anteriores. Se calcula aquí y no
     * en la vista porque depende del ancho que el usuario haya arrastrado
     * (LDT-17), y ése ya está resuelto unas líneas más arriba.
     *
     * Una columna sin ancho declarado no se puede fijar: su medida la decide el
     * navegador al pintar, y sin saberla no hay forma de decir dónde empieza la
     * siguiente. Se deja pasar sin fijar en vez de fijarla mal.
     *
     * @param  array<int, array<string, mixed>>  $cabeceras
     * @return array<int, array<string, mixed>>
     */
    /**
     * El nombre de la variable CSS que lleva el ancho de una columna.
     *
     * Vive en un método porque lo escriben dos lados —aquí al componer el
     * desplazamiento, y el mango de redimensionar al arrastrar—, y si se
     * separan las fijadas dejan de recolocarse sin que nada avise.
     *
     * El índice puede traer puntos (`category.name`), que en un nombre de
     * propiedad CSS no valen.
     */
    public function variableDeAncho(string $index): string
    {
        return '--zygma-table-col-'.str_replace('.', '-', $index);
    }

    private function calcularDesplazamientos(array $cabeceras): array
    {
        $hayFijadas = false;
        foreach ($cabeceras as $cabecera) {
            if (! ($cabecera['hidden'] ?? false) && ($cabecera['pinned'] ?? false)) {
                $hayFijadas = true;

                break;
            }
        }

        if (! $hayFijadas) {
            return $cabeceras;
        }

        // Fijar es «fijar hasta aquí», como en una hoja de cálculo: lo que va
        // delante de una columna fijada se fija con ella. Si no, al desplazarse
        // se irían las casillas y las acciones —verías de qué fila se trata sin
        // poder tocarla— y una fijada suelta en medio acabaría flotando encima
        // de las que pasan por debajo.
        $visibles = array_values(array_filter(
            $cabeceras,
            fn (array $c): bool => ! ($c['hidden'] ?? false),
        ));

        $hasta = -1;
        foreach ($visibles as $i => $cabecera) {
            if ($cabecera['pinned'] ?? false) {
                $hasta = $i;
            }
        }

        if ($hasta < 0) {
            return $cabeceras;
        }

        // El desplazamiento se acumula como una expresión CSS y no como un
        // número, por la columna de acciones: su ancho cambia al abrirla, y lo
        // gobierna una variable. Escrito así, lo que va detrás se recoloca solo
        // cuando esa columna crece, sin recalcular nada desde el servidor.
        $piezas = [];
        $fijadas = [];

        foreach ($visibles as $i => $cabecera) {
            if ($i > $hasta) {
                break;
            }

            $fijadas[$cabecera['index']] = $piezas === [] ? '0px' : 'calc('.implode(' + ', $piezas).')';

            if ($cabecera['index'] === 'action') {
                $piezas[] = 'var(--zygma-table-acciones, '.($cabecera['width'] ?: '6.5rem').')';

                continue;
            }

            // Sin ancho declarado no se sabe dónde acaba, así que ésta es la
            // última que se puede fijar: la siguiente iría a un sitio inventado.
            if (empty($cabecera['width'])) {
                break;
            }

            // El ancho entra como variable y no como número, igual que el de la
            // columna de acciones y por la misma razón: puede cambiar sin pasar
            // por el servidor.
            //
            // Al arrastrar el mango, el ancho se escribe en el `th` y el
            // servidor no se entera hasta que sueltas. Con el número cocido, el
            // `left` de las fijadas de la derecha se quedaba en el valor viejo y
            // ésas seguían clavadas donde ya no les tocaba: al ensanchar SKU
            // 120px, la fijada siguiente se solapaba 120px con ella hasta soltar.
            // Con la variable, el mango la mueve y todas se recolocan solas.
            $piezas[] = 'var('.$this->variableDeAncho($cabecera['index']).', '.$cabecera['width'].')';
        }

        $ultima = array_key_last($fijadas);

        foreach ($cabeceras as $i => $cabecera) {
            $fijada = isset($fijadas[$cabecera['index']]);

            $cabeceras[$i]['pinned'] = $fijada;

            if (! $fijada) {
                continue;
            }

            $cabeceras[$i]['offset'] = $fijadas[$cabecera['index']];

            // La última lleva la marca del corte. Sin una señal en el límite, el
            // contenido pasa por debajo sin que se entienda que son dos planos.
            $cabeceras[$i]['pinnedEdge'] = $cabecera['index'] === $ultima;
        }

        return $cabeceras;
    }

    /**
     * Fija o suelta una columna.
     *
     * El índice llega del navegador, así que se comprueba contra las columnas
     * declaradas: sin eso, cualquier nombre acabaría en la preferencia y se
     * quedaría ahí para siempre.
     */
    public function togglePinnedColumn(string $index): void
    {
        foreach ($this->columns() as $column) {
            if ($column->index !== $index) {
                continue;
            }

            if (! $this->allowsViewSetting('pin')) {
                return;
            }

            // La vista sólo ofrece el chinche donde hay ancho declarado y
            // fuera de la columna de acciones, y este método tiene que
            // comprobar lo mismo: el botón no está, pero el método sigue
            // siendo alcanzable desde el payload. Fijar una columna sin ancho
            // deja al motor sin saber dónde acaba, y las siguientes se
            // desplazan sobre una medida que no existe: se solapan. Es el
            // mismo patrón que cerró LDT-28, aquí en su versión visual.
            if (! $column->hasWidth() || $index === 'action') {
                return;
            }

            $actual = $this->pinnedColumns[$index] ?? $column->isPinned();
            $this->pinnedColumns[$index] = ! $actual;

            return;
        }
    }

    /**
     * Pone la columna de acciones al final, detrás del orden que dejó el usuario.
     *
     * Se declara donde sea y el motor la coloca, así ninguna tabla depende de
     * acordarse. Va al final porque la fila se lee primero por sus datos: las
     * acciones son lo último que se busca, no lo primero que se ve (LDT-56).
     *
     * @param  array<int, Column>  $columnas
     * @return array<int, Column>
     */
    private function ordenarColumnas(array $columnas): array
    {
        $columnas = $this->aplicarOrdenDelUsuario($columnas);

        $acciones = array_filter($columnas, fn (Column $c): bool => $c->index === 'action');

        if ($acciones === []) {
            return $columnas;
        }

        $resto = array_filter($columnas, fn (Column $c): bool => $c->index !== 'action');

        return [...array_values($resto), ...array_values($acciones)];
    }

    /**
     * Coloca las columnas donde las dejó el usuario.
     *
     * Ordenar por la posición en `columnOrder` en vez de reconstruir la lista
     * a partir de ella es lo que hace que sobrevivir a un cambio de `columns()`
     * no cueste código: lo que no está en la lista se va al final, y como los
     * sorts de PHP 8 son estables, entre sí conservan el orden declarado.
     *
     * El efecto que hay que conocer: si añades una columna a `columns()`, quien
     * ya había reordenado la verá a la derecha del todo hasta que restablezca
     * la vista. Quien no tocó nada la ve en su sitio.
     *
     * @param  array<int, Column>  $columnas
     * @return array<int, Column>
     */
    private function aplicarOrdenDelUsuario(array $columnas): array
    {
        if ($this->columnOrder === []) {
            return $columnas;
        }

        $posicion = array_flip($this->columnOrder);

        usort(
            $columnas,
            fn (Column $a, Column $b): int => ($posicion[$a->index] ?? PHP_INT_MAX) <=> ($posicion[$b->index] ?? PHP_INT_MAX)
        );

        return $columnas;
    }

    /**
     * Guarda el ancho de una columna después de arrastrarla.
     *
     * El índice y la medida llegan del navegador, así que se comprueban las
     * dos: la columna tiene que existir y el ancho queda entre 60 y 800px. Sin
     * el mínimo, un tirón rápido deja una columna de cero píxeles que ya no se
     * puede volver a agarrar con el ratón.
     */
    public function setColumnWidth(string $index, int $width): void
    {
        foreach ($this->columns() as $column) {
            if ($column->index !== $index) {
                continue;
            }

            if (! $this->allowsViewSetting('resize')) {
                return;
            }

            // Una columna que declara que no se redimensiona tampoco puede
            // hacerlo desde el payload: el mango no se pinta, pero el método
            // sigue siendo alcanzable.
            if (! $column->isResizable()) {
                return;
            }

            $this->columnWidths[$index] = max(60, min(800, $width));

            return;
        }
    }

    /** Devuelve los anchos a lo que declara el código. */
    public function resetColumnWidths(): void
    {
        $this->columnWidths = [];
    }

    /**
     * Deja la tabla como la entregó el código: todas las columnas visibles y
     * con el ancho declarado.
     *
     * Es una sola acción y no dos porque el usuario no distingue entre «he
     * escondido cosas» y «he movido anchos»: lo que quiere es volver a como
     * estaba.
     */
    public function resetTableView(): void
    {
        $this->hiddenColumns = [];
        $this->columnWidths = [];
        $this->pinnedColumns = [];
        $this->columnOrder = [];
    }

    /** Si el usuario ha tocado algo que se pueda restablecer. */
    public function tableViewIsCustomized(): bool
    {
        return $this->hiddenColumns !== []
            || $this->columnWidths !== []
            || $this->pinnedColumns !== []
            || $this->columnOrder !== [];
    }

    /**
     * Muestra u oculta una columna desde el selector.
     *
     * El índice llega del navegador, así que se comprueba contra `columns()` y
     * contra el candado: sin eso, cualquiera podría esconder la columna de
     * acciones editando el payload.
     */
    public function toggleColumn(string $index): void
    {
        if (! $this->allowsViewSetting('hide')) {
            return;
        }

        foreach ($this->headers() as $header) {
            if ($header['index'] !== $index) {
                continue;
            }

            if ($header['locked']) {
                return;
            }

            $this->hiddenColumns = in_array($index, $this->hiddenColumns, true)
                ? array_values(array_diff($this->hiddenColumns, [$index]))
                : [...$this->hiddenColumns, $index];

            return;
        }
    }

    /** Devuelve todas las columnas a la vista. */
    public function showAllColumns(): void
    {
        if (! $this->allowsViewSetting('hide')) {
            return;
        }

        $this->hiddenColumns = [];
    }

    /**
     * Mueve una columna `$delta` puestos a la izquierda o a la derecha.
     *
     * Un desplazamiento y no una posición de destino porque es lo que tienen
     * los dos que llaman —el teclado da pasos, el arrastre calcula el suyo— y
     * porque una posición absoluta llegada del navegador habría que acotarla
     * aquí igual.
     *
     * El paso se cuenta sobre las columnas que se ven, pero se guarda el orden
     * de todas. Si se contara sobre todas, mover una columna que tiene tres
     * escondidas al lado pediría cuatro pulsaciones para que algo se moviera en
     * pantalla, y la primera parecería que no hizo nada.
     *
     * Un delta de cero se para aquí y no más abajo: sin este corte, la columna
     * se busca a sí misma como vecina, se saca de la lista antes de localizarla
     * y acaba insertada al principio.
     */
    public function moveColumn(string $index, int $delta): void
    {
        if (! $this->allowsViewSetting('move')) {
            return;
        }

        if ($delta === 0) {
            return;
        }

        $todas = [];
        $visibles = [];

        foreach ($this->headers() as $cabecera) {
            // La de acciones se queda fuera del orden entero, y por eso tampoco
            // se puede mover: su sitio lo decide el motor por la misma razón
            // por la que va al final (LDT-56), y dejarla suelta lo desharía.
            if ($cabecera['index'] === 'action') {
                continue;
            }

            $todas[] = $cabecera['index'];

            if (! ($cabecera['hidden'] ?? false)) {
                $visibles[] = $cabecera['index'];
            }
        }

        // Una columna escondida no está en `$visibles`, así que tampoco se
        // mueve: no hay nada que arrastrar ni que ver moverse.
        $desde = array_search($index, $visibles, true);

        if ($desde === false) {
            return;
        }

        // Con quién se cruza. Si no hay nadie —ya está en la punta, o el delta
        // se pasa de largo— no se mueve, en vez de recolocarla al otro extremo.
        $vecino = $visibles[$desde + $delta] ?? null;

        if ($vecino === null) {
            return;
        }

        array_splice($todas, (int) array_search($index, $todas, true), 1);

        $destino = (int) array_search($vecino, $todas, true);
        array_splice($todas, $delta > 0 ? $destino + 1 : $destino, 0, [$index]);

        $this->columnOrder = $todas;
    }

    /** Aplica relaciones, agregados, búsqueda, filtros y orden sobre la base. */
    protected function applyTable(Builder $query): Builder
    {
        return $this->applySort(
            $this->applyGroup(
                $this->applyFilters($this->applySearch($this->applyAggregates($this->applyEagerLoads($query))))
            )
        );
    }

    /**
     * La columna por la que se agrupa ahora, o `null`.
     *
     * Aquí pasa la aduana: `$groupBy` es pública y llega del navegador, así
     * que solo vale un índice que además declare `groupable()`. Un índice de
     * una columna que existe pero no se ofrece para agrupar se descarta igual
     * que uno inventado (LDT-28).
     */
    public function activeGroup(): ?Column
    {
        if ($this->groupBy === '') {
            return null;
        }

        foreach ($this->columns() as $column) {
            if ($column->index === $this->groupBy && $column->isGroupable()) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Las columnas que se ofrecen para agrupar, para pintar el selector.
     *
     * @return array<int, array{index: string, label: string, icon: ?string}>
     */
    public function groupableColumns(): array
    {
        $columnas = [];

        foreach ($this->columns() as $column) {
            if ($column->isGroupable()) {
                $columnas[] = [
                    'index' => $column->index,
                    'label' => $column->label,
                    'icon' => $column->iconName(),
                ];
            }
        }

        return $columnas;
    }

    /**
     * Ordena por la clave del grupo para que sus filas queden contiguas.
     *
     * Va ANTES de `applySort()` a propósito: `orderBy()` acumula, así que el
     * resultado es «la clave del grupo primero, el orden que el usuario eligió
     * dentro». Al revés, el orden del usuario partiría los grupos y el motor
     * pintaría un encabezado por fila.
     *
     * El motor NO reordena al pintar: solo detecta que la clave cambió. Si
     * alguien agrupa sin pasar por aquí, la tabla sale con un encabezado cada
     * pocas filas, que es la señal de que falta este orden.
     */
    protected function applyGroup(Builder $query): Builder
    {
        $columna = $this->activeGroup();

        return $columna === null
            ? $query
            : $query->orderBy($columna->groupKey());
    }

    /**
     * Cuántas filas tiene cada grupo EN TODO EL CONJUNTO, no en la página.
     *
     * Es la diferencia entre un encabezado que informa y uno que miente. Con
     * 25 por página, agrupar la colección ya paginada da «Nu (3)» cuando Nu
     * tiene doce, y nada avisa: el número se lee como el tamaño del grupo.
     *
     * La consulta se clona y se le quitan tres cosas:
     *
     * - **El orden.** Un `GROUP BY` con el `ORDER BY` de la tabla pide que la
     *   columna ordenada esté agrupada, y en Postgres eso es un error y no un
     *   aviso.
     * - **El límite y el desplazamiento.** `paginateTable()` los deja puestos
     *   en la consulta que recibe, así que agregar sobre ella cuenta la
     *   ventana de la página. En la página 2 el desplazamiento vale 25, se
     *   aplica sobre las CUATRO filas del agregado y el resultado es vacío: la
     *   tabla se quedaba sin ningún conteo a partir de la segunda página.
     *
     * `reorder()` solo limpia lo primero, así que los otros dos se quitan del
     * constructor de abajo — no hay un `unlimit()`.
     *
     * @return array<array-key, int> clave del grupo => total
     */
    public function groupCounts(Builder $query): array
    {
        $columna = $this->activeGroup();

        if ($columna === null) {
            return [];
        }

        return $this->contarPor($query, $columna->groupKey());
    }

    /**
     * Cuántas filas hay por cada valor de una columna, sobre la consulta YA
     * acotada y sin la paginación.
     *
     * Lo usan el agrupamiento y el rail de facetas, y por eso vive suelto: son
     * la misma cuenta contada dos veces si cada uno la escribe. Si se separan,
     * la lista dice una cosa y el encabezado de su grupo otra — y las dos se
     * ven a la vez en la misma pantalla.
     *
     * Lo delicado es lo que se DESHACE de la consulta. El orden se quita porque
     * un `ORDER BY` sobre una columna que no está en el `GROUP BY` es un error
     * en Postgres, y el límite y el desplazamiento porque contar la página
     * actual no es contar: la cuenta que sirve es la del conjunto entero.
     *
     * Un valor nulo vuelve con la clave vacía —así traduce PHP el `NULL` de la
     * base—, así que quien lo pinte tiene ahí su «sin valor» sin pedir nada.
     *
     * @param  Builder<Model>  $query
     * @return array<array-key, int> valor => total
     */
    private function contarPor(Builder $query, string $clave): array
    {
        $consulta = (clone $query)->reorder();
        $consulta->getQuery()->limit = null;
        $consulta->getQuery()->offset = null;

        return $consulta
            ->select($clave)
            ->selectRaw('count(*) as total')
            ->groupBy($clave)
            ->pluck('total', $clave)
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * El filtro marcado como faceta, si lo hay.
     *
     * Sólo uno: el rail que la pinta es una columna de la pantalla, no una
     * lista de listas. Si dos lo declaran, gana el primero y el segundo es un
     * descuido — se avisa en vez de elegir en silencio.
     */
    public function faceta(): ?Filter
    {
        $facetas = array_values(array_filter(
            $this->filters(),
            fn (Filter $filtro): bool => $filtro->esFaceta(),
        ));

        if (count($facetas) > 1) {
            throw new LogicException(
                'Dos filtros declaran ->faceta(): «'.$facetas[0]->label.'» y «'.$facetas[1]->label.'». '
                .'El rail pinta una sola, así que elegir por ti sería esconder el error.'
            );
        }

        return $facetas[0] ?? null;
    }

    /**
     * Cuántas filas hay por cada valor de la faceta.
     *
     * **Recibe la consulta SIN filtrar y aplica ella los filtros que tocan.**
     * No es comodidad: la cuenta tiene que salir con todos los filtros puestos
     * MENOS el de la propia faceta, y ésa es justo la combinación que quien
     * llama no tiene a mano — su `$query` ya trae todo aplicado. Pedirle que
     * construya una consulta a medias es pedirle que se equivoque.
     *
     * Por qué la faceta no se cuenta a sí misma: con su filtro aplicado, el
     * valor elegido enseñaría su total y los demás un cero, y entonces el rail
     * deja de servir para lo único que sirve — cambiar de valor sabiendo a
     * dónde vas. Los demás filtros sí cuentan, porque el rail describe lo que
     * hay DENTRO de lo que ya acotaste.
     *
     * @param  Builder<Model>  $query  la consulta base, sin filtros
     * @return array<array-key, int>
     */
    public function facetCounts(Builder $query): array
    {
        $faceta = $this->faceta();

        if ($faceta === null) {
            return [];
        }

        return $this->contarPor(
            $this->applyFilters($query, excepto: $faceta),
            $faceta->claveDeFaceta(),
        );
    }

    /**
     * Carga las relaciones que las columnas nombran con notación de punto.
     *
     * `Column::make('Categoría', 'category.name')` ya dice que necesita
     * `category`; escribir el `with()` a mano en `render()` era repetir esa
     * información, y olvidarlo no rompía nada visible: la tabla pintaba igual y
     * hacía una consulta por fila. Un N+1 que sólo se nota en producción
     * (LDT-13).
     *
     * `with()` es acumulativo y no duplica, así que un componente puede seguir
     * escribiendo el suyo —con restricciones, por ejemplo— sin que estorbe.
     */
    protected function applyEagerLoads(Builder $query): Builder
    {
        $relaciones = [];

        foreach ($this->columns() as $column) {
            $relacion = $column->eagerLoad($query->getModel());

            if ($relacion !== null) {
                $relaciones[] = $relacion;
            }
        }

        return $relaciones === [] ? $query : $query->with(array_unique($relaciones));
    }

    /**
     * Encadena los `withCount`/`withSum`/`withAvg` que declaren las columnas.
     *
     * Van primero porque el orden puede apoyarse en su alias: `sortable()`
     * sobre una columna agregada ordena por un nombre que sólo existe si el
     * agregado ya está en la consulta (LDT-3).
     */
    protected function applyAggregates(Builder $query): Builder
    {
        foreach ($this->columns() as $column) {
            $column->applyAggregate($query);
        }

        return $query;
    }

    /**
     * Aplica cada filtro declarado con el valor de su propiedad.
     *
     * El valor no se configura: sale de la convención `filter*`, la misma que
     * ya gobierna `clearFilters()` y el reseteo de página. `Filter::make('Rol',
     * 'role')` lee de `$filterRole` (LDT-1).
     */
    protected function applyFilters(Builder $query, ?Filter $excepto = null): Builder
    {
        foreach ($this->filters() as $filter) {
            if ($excepto !== null && $filter->index === $excepto->index) {
                continue;
            }

            $property = $filter->property();

            if (! property_exists($this, $property)) {
                // Sin la propiedad, PHP devolvería null y el filtro no haría
                // nada nunca: un control muerto que nadie relaciona con esto.
                throw new LogicException(
                    "El filtro «{$filter->index}» espera la propiedad pública \${$property} en ".static::class.'.'
                );
            }

            $filter->apply($query, $this->{$property});
        }

        return $query;
    }

    /**
     * Si la barra ofrece el selector de columnas del buscador.
     *
     * Apagado por defecto: una tabla con dos columnas buscables no gana nada
     * con un control para elegir entre ellas, y sí paga el sitio que ocupa.
     * Se enciende donde de verdad estorbe el ruido.
     *
     * Método y no propiedad: PHP no deja redeclarar la de un trait con otro
     * valor, y la clase que lo intente muere al componerse.
     */
    protected function scopedSearch(): bool
    {
        return false;
    }

    public function hasScopedSearch(): bool
    {
        return $this->scopedSearch() && count($this->searchScopeOptions()) > 1;
    }

    /**
     * La columna que sostiene la búsqueda cuando se quedaría sin ninguna.
     *
     * Es un **suelo, no un candado**: se puede desmarcar mientras quede otra
     * marcada, y sólo vuelve cuando el usuario se queda sin ninguna. Fijarla de
     * verdad daría la misma predecibilidad al precio de no poder buscar nunca
     * excluyéndola, que en la columna identificadora es justo lo que a veces se
     * quiere.
     *
     * Por defecto la primera buscable, que es la que identifica la fila.
     */
    protected function pinnedSearchColumn(): ?string
    {
        return array_column($this->searchScopeOptions(), 'index')[0] ?? null;
    }

    /**
     * Si esta tabla tiene algo contra lo que buscar.
     *
     * Una tabla sin columnas `searchable()` no pinta buscador. La alternativa
     * era enseñar un campo que se traga lo que escribas sin hacer nada, y un
     * control que no responde es peor que un control que no está: el usuario no
     * concluye «aquí no se busca», concluye «esto está roto».
     *
     * No se fuerza que la primera columna sea buscable: una tabla puede no
     * querer búsqueda —un panel de totales, un histórico corto— y decidirlo por
     * ella sería magia que luego hay que desandar.
     */
    public function hasSearch(): bool
    {
        return $this->searchScopeOptions() !== [];
    }

    /**
     * Las columnas buscables con su etiqueta, para pintarlas en el selector.
     *
     * @return array<int, array{index: string, label: string}>
     */
    public function searchScopeOptions(): array
    {
        $columnas = array_filter(
            $this->columns(),
            fn (Column $column): bool => $column->isSearchable(),
        );

        return array_values(array_map(fn (Column $column): array => [
            'index' => $column->index,
            'label' => $column->label,
        ], $columnas));
    }

    /**
     * Quita del ámbito una columna, o lo devuelve a «todas» si queda vacío.
     *
     * El índice llega del navegador, así que se comprueba contra las columnas
     * buscables: sin eso, cualquier nombre acabaría en `$searchIn` y la
     * búsqueda no encontraría nada sin decir por qué.
     */
    public function toggleSearchScope(string $index): void
    {
        $buscables = array_column($this->searchScopeOptions(), 'index');

        if (! in_array($index, $buscables, true)) {
            return;
        }

        $this->searchIn = in_array($index, $this->searchIn, true)
            ? array_values(array_diff($this->searchIn, [$index]))
            : [...$this->searchIn, $index];

        // Sin ninguna columna la búsqueda no tendría dónde mirar: no encontraría
        // nada y no habría forma de saber por qué. En vez de bloquear el clic
        // —que obliga a adivinar por qué esa casilla no responde—, se cae a la
        // columna de suelo y el aviso dice en cuál quedó.
        if ($this->searchIn === []) {
            $suelo = $this->pinnedSearchColumn();
            $this->searchIn = $suelo !== null ? [$suelo] : [];
        }

        $this->resultSetChanged();
    }

    /** Devuelve la búsqueda a todas las columnas. */
    public function clearSearchScope(): void
    {
        $this->searchIn = array_column($this->searchScopeOptions(), 'index');
        $this->resultSetChanged();
    }

    /**
     * Las columnas contra las que busca esta tabla, ya resueltas.
     *
     * Existe para que algo de fuera pueda preguntarlo —hoy el test que
     * comprueba que cada una tiene su índice—, en vez de que haya que mantener
     * a mano una lista paralela de lo que ya está declarado aquí.
     *
     * Las que buscan por closure no aparecen: el motor no puede saber qué
     * columna toca una consulta escrita a mano.
     *
     * @return array<int, string>
     */
    public function searchableColumns(): array
    {
        $columnas = array_filter(
            $this->columns(),
            fn (Column $column): bool => $column->isSearchable() && ! $column->searchesWithClosure(),
        );

        return array_values(array_map(
            fn (Column $column): string => $column->searchColumn(),
            $columnas,
        ));
    }

    /**
     * Las columnas en las que se busca. Empieza con todas marcadas.
     *
     * Arranca llena y no vacía porque el control las enseña: decir «Todas» con
     * las casillas en blanco es decir dos cosas distintas a la vez, y la que
     * gana es la que se ve.
     *
     * **No se recuerda entre visitas**, y es deliberado: acotar la búsqueda es
     * una pregunta sobre los datos de ahora, igual que un filtro, y volver a un
     * módulo con la búsqueda acotada sin acordarte de por qué es peor que volver
     * a acotarla —la misma razón por la que no se guardan el orden ni los
     * filtros—.
     *
     * @var array<int, string>
     */
    #[Locked]
    public array $searchIn = [];

    /**
     * Cuántos caracteres hacen falta para que la búsqueda salga a buscar.
     *
     * Con uno solo, `%a%` coincide con casi todo: se recorre la tabla entera
     * para devolverla entera, que es el peor caso posible de esta consulta y
     * además no le sirve a nadie. Dos es el mínimo con el que un término
     * empieza a acotar.
     *
     * Se sobrescribe en la tabla que lo necesite: un catálogo de tallas donde
     * «S» y «M» son valores reales quiere `1`.
     *
     * Es un método y no una propiedad porque PHP no deja redeclarar la de un
     * trait con otro valor —la clase que lo intente muere al componerse—, y
     * porque así se declara como todo lo demás del motor: `columns()`,
     * `filters()`, `defaultSort()`.
     */
    protected function minSearchLength(): int
    {
        return 2;
    }

    /**
     * Parte el término en «dónde buscar» y «qué buscar».
     *
     * `sku:ABC-12` acota la búsqueda a esa columna; sin prefijo se buscan todas.
     * El ámbito queda escrito en lo que el usuario está viendo, así que no hay
     * un modo recordado en alguna parte capaz de devolver «no hay resultados»
     * sobre algo que sí existe.
     *
     * **Un prefijo que no nombra una columna buscable no es un prefijo.** Pegar
     * `http://ejemplo.com` en el buscador tiene que buscar eso, no quedarse
     * buscando `//ejemplo.com` en una columna llamada `http`.
     *
     * @return array{0: string, 1: ?Column} el término, y la columna si se acotó
     */
    private function parseSearch(string $search): array
    {
        $search = trim($search);

        if (! str_contains($search, ':')) {
            return [$search, null];
        }

        [$prefijo, $resto] = explode(':', $search, 2);
        $prefijo = mb_strtolower(trim($prefijo));

        foreach ($this->columns() as $column) {
            if ($column->isSearchable() && mb_strtolower($column->index) === $prefijo) {
                return [trim($resto), $column];
            }
        }

        return [$search, null];
    }

    protected function applySearch(Builder $query): Builder
    {
        [$termino, $acotada] = $this->parseSearch($this->search);

        // El prefijo escrito gana sobre el selector: es más específico, y lo
        // acabas de teclear.
        $columns = $acotada !== null
            ? [$acotada]
            : array_filter(
                $this->columns(),
                fn (Column $column): bool => $column->isSearchable()
                    // Sin selector, `$searchIn` puede llegar vacío: entonces
                    // se buscan todas, que es el comportamiento de siempre.
                    && ($this->searchIn === [] || in_array($column->index, $this->searchIn, true)),
            );

        // `mb_strlen` y no `strlen`: buscar «ño» son dos caracteres, no tres.
        // Se mide el término y no lo escrito: en `sku:ab` lo que se busca es
        // `ab`, y el prefijo no cuenta como parte de la pregunta.
        if (mb_strlen($termino) < $this->minSearchLength() || $columns === []) {
            return $query;
        }

        // El `where` envolvente agrupa el OR: sin él, un filtro aplicado
        // después se colaría dentro de la búsqueda en vez de acotarla.
        return $query->where(function (Builder $builder) use ($columns, $termino): void {
            foreach ($columns as $column) {
                $column->applySearch($builder, $termino);
            }
        });
    }

    /**
     * Los prefijos que acepta el buscador de esta tabla, para enseñarlos.
     *
     * Una función que sólo conoce quien leyó el código no existe: la vista los
     * usa en el marcador de posición del campo, que es donde el usuario mira.
     *
     * @return array<int, string>
     */
    public function searchPrefixes(): array
    {
        $columnas = array_filter(
            $this->columns(),
            fn (Column $column): bool => $column->isSearchable(),
        );

        return array_values(array_map(fn (Column $column): string => $column->index, $columnas));
    }

    /**
     * Deja cualquier orden en la única forma que se lee hacia dentro: una lista.
     *
     * Acepta también la forma vieja —un solo criterio como array asociativo—
     * porque `defaultSort()` lo escribe quien monta la tabla, y cambiar lo que
     * ese método debe devolver rompería todas las tablas ya escritas. En un
     * paquete que va a acabar en otros proyectos eso no es una molestia.
     *
     * Y hace de aduana, porque por aquí pasa también `$sort`, que es pública y
     * llega del navegador: descarta lo que no tenga forma de criterio, deja la
     * dirección en `asc` o `desc`, quita columnas repetidas —ordenar dos veces
     * por lo mismo no significa nada— y corta en `MAX_SORT`.
     *
     * Lo que **no** hace es comprobar que la columna exista: eso necesita
     * `columns()`, y se hace donde se usa.
     *
     * @param  array<mixed>  $sort
     * @return array<int, array{column: string, direction: string}>
     */
    private function normalizarSort(array $sort): array
    {
        if ($sort === []) {
            return [];
        }

        // La forma vieja: `['column' => 'name', 'direction' => 'asc']`.
        if (array_key_exists('column', $sort)) {
            $sort = [$sort];
        }

        $limpio = [];

        foreach ($sort as $criterio) {
            if (! is_array($criterio) || ! isset($criterio['column']) || ! is_string($criterio['column'])) {
                continue;
            }

            // Indexado por columna: la repetida se queda con su primera
            // aparición, que es la de más prioridad.
            $limpio[$criterio['column']] ??= [
                'column' => $criterio['column'],
                'direction' => ($criterio['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            ];

            if (count($limpio) >= self::MAX_SORT) {
                break;
            }
        }

        return array_values($limpio);
    }

    /**
     * Ordena por una columna, reemplazando el orden o añadiéndose al final.
     *
     * Existe porque con una lista la cabecera ya no puede escribir el orden con
     * un `$set` de una línea sin duplicar aquí la validación. Con un solo
     * criterio sí podía, y por eso hasta LDT-11 este método no hacía falta.
     *
     * Clic simple reemplaza: es lo que espera quien no sabe que el orden
     * anidado existe. Añadir es un gesto aparte y explícito.
     */
    public function sortBy(string $index, bool $append = false): void
    {
        $ordenable = null;

        foreach ($this->columns() as $column) {
            if ($column->index === $index && $column->isSortable()) {
                $ordenable = $column;

                break;
            }
        }

        // El índice llega del navegador, así que se comprueba contra
        // `columns()` igual que en `toggleColumn()`. Y contra `sortable()`: el
        // botón no se pinta, pero el método sigue siendo alcanzable.
        if ($ordenable === null) {
            return;
        }

        $actual = $this->normalizarSort($this->sort);

        $direccion = 'asc';
        foreach ($actual as $criterio) {
            if ($criterio['column'] === $index) {
                $direccion = $criterio['direction'] === 'asc' ? 'desc' : 'asc';

                break;
            }
        }

        if (! $append) {
            $this->sort = [['column' => $index, 'direction' => $direccion]];

            return;
        }

        // Añadir una columna que ya estaba no la duplica: le da la vuelta donde
        // esté, que es lo que espera quien vuelve a pulsarla.
        $nuevo = [];
        $estaba = false;

        foreach ($actual as $criterio) {
            if ($criterio['column'] === $index) {
                $estaba = true;
                $criterio['direction'] = $direccion;
            }

            $nuevo[] = $criterio;
        }

        if (! $estaba) {
            $nuevo[] = ['column' => $index, 'direction' => $direccion];
        }

        $this->sort = $this->normalizarSort($nuevo);
    }

    /**
     * `$sort` es pública: `$set('sort', …)` sigue siendo alcanzable desde el
     * navegador con cualquier forma. Se normaliza al entrar para que la
     * propiedad cumpla siempre lo que promete su tipo — la vista pinta la
     * prioridad leyéndola, y una forma vieja ahí la dejaría sin pintar.
     */
    public function updatedSort(): void
    {
        $this->sort = $this->normalizarSort($this->sort);
    }

    /**
     * La cadena de orden que la consulta va a aplicar de verdad.
     *
     * Existe para que la cabecera y la consulta no puedan discrepar, que es la
     * misma razón por la que el nombre de la variable de ancho lo da el
     * servidor. Sin esto la cabecera numeraba por `$sort` en crudo y anunciaba
     * un «2» sobre una columna que `applySort()` había descartado por no
     * declarar `sortable()`: una cadena que la consulta no tenía.
     *
     * @return array<int, array{column: string, direction: string}>
     */
    public function activeSort(): array
    {
        $ordenables = [];

        foreach ($this->columns() as $column) {
            if ($column->isSortable()) {
                $ordenables[$column->index] = true;
            }
        }

        return array_values(array_filter(
            $this->normalizarSort($this->sort),
            fn (array $criterio): bool => isset($ordenables[$criterio['column']]),
        ));
    }

    /** Si el orden de ahora es algo que el usuario decidió, o el que trae el código. */
    public function sortIsCustomized(): bool
    {
        return $this->activeSort() !== $this->normalizarSort($this->defaultSort());
    }

    /**
     * Quita un criterio de la cadena.
     *
     * La vía para deshacer parte de un orden anidado sin rehacerlo entero, y la
     * única que existe sin ratón ni `shift`: la cadena se opera desde la chapa
     * de la barra, no desde la cabecera (LDT-11).
     *
     * Quitar el último no deja la tabla sin orden: `applySort()` cae al
     * declarado, que es lo que garantiza que paginar sea estable.
     */
    public function removeSort(string $index): void
    {
        $this->sort = array_values(array_filter(
            $this->activeSort(),
            fn (array $criterio): bool => $criterio['column'] !== $index,
        ));
    }

    /** Devuelve el orden al que declara el código. */
    public function resetSort(): void
    {
        $this->sort = $this->normalizarSort($this->defaultSort());
    }

    protected function applySort(Builder $query): Builder
    {
        $ordenables = [];

        foreach ($this->columns() as $column) {
            // Sólo las que declaran `sortable()`. La cabecera de una que no lo
            // declara no pinta botón, pero `$sort` es pública y llega del
            // navegador: sin esto se ordenaría por ella desde el payload.
            if ($column->isSortable()) {
                $ordenables[$column->index] = $column;
            }
        }

        $usadas = [];

        // Un criterio inválido ya viene descartado por `activeSort()`, y sólo
        // él: tumbar el orden entero significaría que un índice inventado desde
        // el navegador se lleva por delante los criterios que sí valían.
        foreach ($this->activeSort() as $criterio) {
            $columna = $ordenables[$criterio['column']]->sortColumn();
            $query->orderBy($columna, $criterio['direction']);
            $usadas[] = $columna;
        }

        // Sin ningún criterio válido se cae al declarado: `$sort` viaja desde el
        // navegador y una tabla sin orden ninguno pagina mal (ver el desempate).
        if ($usadas === []) {
            foreach ($this->normalizarSort($this->defaultSort()) as $criterio) {
                // `defaultSort()` lo escribe el componente, así que aquí no se
                // descarta lo desconocido: se pasa tal cual y que hable la base.
                $columna = isset($ordenables[$criterio['column']])
                    ? $ordenables[$criterio['column']]->sortColumn()
                    : $criterio['column'];
                $query->orderBy($columna, $criterio['direction']);
                $usadas[] = $columna;
            }
        }

        return $this->applyTiebreaker($query, $usadas);
    }

    /**
     * Desempata el orden con la clave primaria.
     *
     * Ordenar por una columna con valores repetidos deja el orden entre iguales
     * sin definir: la base puede devolverlos en distinto orden en cada consulta,
     * y como paginar son consultas distintas, **una fila puede salir en dos
     * páginas y otra en ninguna**. Medido en el módulo de ejemplo ordenando por
     * `is_active`: doce de las veinticinco filas de la primera página volvían a
     * aparecer en la segunda.
     *
     * Se añade siempre y sin configurar nada —regla 6 de la casa—: un orden que
     * sólo es estable si alguien se acuerda de pedirlo no es estable.
     */
    /** @param  array<int, string>  $columnas */
    protected function applyTiebreaker(Builder $query, array $columnas): Builder
    {
        $clave = $query->getModel()->getQualifiedKeyName();

        // Si ya se ordena por la clave —en cualquier posición de la cadena, no
        // sólo la última— repetirla no aporta y ensucia el SQL.
        if (in_array($clave, $columnas, true) || in_array($query->getModel()->getKeyName(), $columnas, true)) {
            return $query;
        }

        return $query->orderBy($clave);
    }

    /**
     * Qué propiedades, al cambiar, alteran el conjunto de resultados.
     *
     * Sólo las que este trait posee. Un concern que aporte las suyas —el
     * selector de estado de `HasSoftDeletes`, por ejemplo— resetea la página
     * desde su propio hook.
     */
    protected function changesResultSet(string $property): bool
    {
        return in_array($property, ['search', 'quantity', 'groupBy'], true)
            || str_starts_with($property, 'filter');
    }

    /** @return array<int, string> */
    protected function filterProperties(): array
    {
        return array_values(array_filter(
            array_keys(get_object_vars($this)),
            fn (string $property): bool => str_starts_with($property, 'filter'),
        ));
    }
}
