<?php

declare(strict_types=1);

namespace Zygma\Tables\Concerns;

use Zygma\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * Una fila despliega filas hijas: una tabla dentro de la fila padre (LDT-55).
 *
 * El caso que lo pide es ver las cuentas de una persona sin salir del listado.
 * No es un detalle pintado libre — la hija tiene sus propias cabeceras, sus
 * casillas y su propia acción de añadir, y esa es la diferencia que decide todo
 * lo demás.
 *
 * **Las hijas no entran en el resultado del padre.** Ni en el paginador, ni en
 * los totales del pie, ni en el orden. Es la misma forma que `HasPinnedRow`, y
 * por la misma razón: la tabla promete que lo que ves es lo que cumple lo que
 * pediste, y cuando algo tiene que convivir con esa garantía sin romperla, se
 * pone al lado y no dentro (LDT-27).
 *
 * **Las columnas de la hija son `Column` normales**, declaradas en
 * `childColumns()`. La vista pinta sus celdas con `@cell` bajo el prefijo
 * `child.`, igual que pinta las del padre. **Y comparten la rejilla del
 * padre**: cada una se declara bajo la columna del padre en la que cae, y la
 * hija se lee como una extensión de la fila y no como otra tabla. La columna
 * presta el ancho, no el significado: el bloque abre con sus propias
 * cabeceras, porque lo que se guarda de una hija no es lo del padre. Se descartó montar un componente
 * Livewire por fila abierta: daba selección, orden y acciones gratis, pero son
 * N componentes vivos por pantalla y es el camino por el que rappasoft llegó a
 * 131 traits.
 *
 * **Se cargan al abrir**, en una consulta para todas las filas abiertas, y
 * ninguna si no hay nada abierto. Traerlas con el padre habría costado las
 * hijas de las 25 filas de la página aunque no se abriera una sola.
 *
 * **Vive en el núcleo** porque pasa la pregunta que ordena todo: consultar una
 * relación y pintarla es Laravel, PHP y Livewire y nada más. Opcional como
 * `HasSelection` y `HasExport`, que también se ponen con un `use` — opcional y
 * complemento no son lo mismo.
 *
 * **La selección del padre arrastra a sus hijas**, y se puede soltar una suelta:
 * el estado son los padres marcados —que guarda `HasSelection`— más las hijas
 * excluidas, que guarda éste. La acción masiva las alcanza por
 * `selectedChildQuery()`, aparte del de los padres, para que cada acción diga
 * sobre qué modelo actúa en vez de que el motor lo adivine.
 */
trait HasChildRows
{
    /**
     * Las claves de las filas abiertas.
     *
     * `string` y no `int` por LDT-6: hay tablas con clave UUID y ULID, y tipar
     * esto como entero las rompe en silencio, porque PHP coacciona `"12"` a
     * `12` sin quejarse y el fallo sólo aparece con la primera clave no
     * numérica.
     *
     * `#[Locked]` porque ninguna vista la enlaza: se abre y se cierra por los
     * métodos de abajo. Sin el candado, `$set('openChildRows', [...])` desde el
     * navegador sería una vía abierta, que es justo lo que LDT-28 cerró para
     * las preferencias de vista.
     *
     * @var array<int, string>
     */
    #[Locked]
    public array $openChildRows = [];

    /**
     * Abre la fila, o la cierra si ya lo estaba.
     *
     * Varias a la vez, a propósito: el caso es comparar las cuentas de dos
     * personas, y cerrar la anterior al abrir la siguiente obligaría a ir y
     * volver. Es lo contrario que `HasPinnedRow`, donde sólo hay una fila
     * fijada — allí varias empezarían a ser otra tabla encima de la tabla; aquí
     * cada hija está dentro de su padre y no compite con nada.
     */
    public function toggleChildRows(string|int $key): void
    {
        $key = (string) $key;

        $this->openChildRows = in_array($key, $this->openChildRows, true)
            ? array_values(array_diff($this->openChildRows, [$key]))
            : [...$this->openChildRows, $key];
    }

    public function isChildRowsOpen(string|int $key): bool
    {
        return in_array((string) $key, $this->openChildRows, true);
    }

    public function hasOpenChildRows(): bool
    {
        return $this->openChildRows !== [];
    }

    public function closeAllChildRows(): void
    {
        $this->openChildRows = [];
    }

    /**
     * Cerrar lo abierto y olvidar las hijas soltadas cuando el conjunto cambia.
     *
     * Al buscar o filtrar, una fila abierta puede dejar de existir: quedarían
     * filas hijas colgando de un padre que ya no se ve.
     *
     * Las exclusiones se van con ella porque son una corrección SOBRE la
     * selección, y `updating()` acaba de vaciar la selección. Si se quedaran,
     * volver a marcar a ese padre con otro filtro lo dejaría en parcial por una
     * hija que el usuario soltó en otra búsqueda.
     *
     * Cambiar de página no pasa por aquí, y está bien así: la selección
     * sobrevive a la paginación, así que sus exclusiones también tienen que
     * sobrevivir; y una fila abierta de otra página no cuesta nada, porque
     * `loadChildRows()` sólo carga las que están en la que se ve.
     *
     * Lo llama el núcleo desde `updating()`, donde ya se resetea la página, y
     * no un `updatedX()` de este trait: así `HasTable` funciona sin él.
     */
    public function resetChildRows(): void
    {
        $this->closeAllChildRows();
        $this->excludedChildren = [];
    }

    /**
     * Las hijas soltadas a mano, por su clave.
     *
     * Marcar al padre arrastra a todas; desmarcar una hija la apunta aquí y el
     * padre pasa a «parcial». Sin esta lista, la pantalla enseñaría seis
     * casillas marcadas mientras la acción actúa sobre cinco.
     *
     * `#[Locked]` y `string` por lo mismo que `$openChildRows`.
     *
     * @var array<int, string>
     */
    #[Locked]
    public array $excludedChildren = [];

    /**
     * Los padres de la página que tienen alguna hija soltada, por su clave.
     *
     * Lo calcula `loadChildRows()` en cada render y sirve para pintar el guion
     * de un padre CERRADO, cuyas hijas no se cargaron. Protegida y no pública:
     * se deriva de `$excludedChildren` y de la página, así que viajar al
     * navegador sólo serviría para que llegara rancia.
     *
     * @var array<int, string>
     */
    protected array $parentsWithExcludedChildren = [];

    /** Suelta una hija de la selección del padre, o la devuelve. */
    public function toggleChildSelection(string|int $key): void
    {
        $key = (string) $key;

        $this->excludedChildren = in_array($key, $this->excludedChildren, true)
            ? array_values(array_diff($this->excludedChildren, [$key]))
            : [...$this->excludedChildren, $key];
    }

    /** Si una hija cuenta como seleccionada: su padre lo está y ella no se soltó. */
    public function isChildSelected(Model $padre, Model $hija): bool
    {
        return $this->isParentSelected($padre)
            && ! in_array((string) $hija->getKey(), $this->excludedChildren, true);
    }

    /**
     * Cómo se pinta la casilla del padre: `all`, `partial` o `none`.
     *
     * `partial` es el guion del indeterminado, y existe porque sin él soltar una
     * hija no se vería en ninguna parte: el padre seguiría marcado del todo
     * mientras la acción alcanza a una menos.
     */
    public function childSelectionState(Model $padre): string
    {
        if (! $this->isParentSelected($padre)) {
            return 'none';
        }

        $hijas = $this->childRowsFor($padre);

        // Cerrada no hay hijas cargadas, pero sus exclusiones siguen vivas y la
        // acción las respeta. Responder `all` aquí era el fallo: soltar una
        // hija, cerrar la fila, y ver la casilla llena sobre una acción que
        // alcanza a una menos.
        if ($hijas === null) {
            return in_array((string) $padre->getKey(), $this->parentsWithExcludedChildren, true)
                ? 'partial'
                : 'all';
        }

        if ($hijas->isEmpty()) {
            return 'all';
        }

        $sueltas = $hijas->contains(
            fn (Model $hija): bool => in_array((string) $hija->getKey(), $this->excludedChildren, true)
        );

        // Con todas las hijas sueltas sigue siendo `partial` y no `none`: el
        // padre está marcado, y la acción sobre padres lo alcanza igual. Decir
        // `none` pintaría la casilla vacía sobre una fila que sí se va a tocar.
        return $sueltas ? 'partial' : 'all';
    }

    /**
     * La consulta de las hijas alcanzadas, para que la acción haga lo suyo.
     *
     * Hermana de `selectedQuery()` y no un reemplazo: aquélla sigue devolviendo
     * padres. Dos puertas y no una ambigua, porque una acción masiva que no sabe
     * sobre qué modelo actúa es una que actúa sobre el equivocado.
     *
     * **Sale como subconsulta.** Con «todas las que coinciden» los padres pueden
     * ser miles y nunca se materializan: las claves viajan dentro del `whereIn`,
     * que es la misma razón por la que `selectedQuery()` devuelve consulta y no
     * colección.
     *
     * @param  Builder<Model>  $parentQuery  la consulta del padre, ya filtrada
     * @return Builder<Model>
     */
    public function selectedChildQuery(Builder $parentQuery): Builder
    {
        // Se parte de la relación sin el `where` de un padre concreto, no del
        // modelo de la hija: así se conserva lo que ella declara —un scope
        // quitado, `onlyTrashed()`, un `where` extra—. Con el modelo a secas,
        // las cuentas eliminadas de la app de origen no salían nunca (LDT-133).
        /** @var HasMany<Model, Model> $relacion */
        $relacion = Relation::noConstraints(fn () => $parentQuery->getModel()->{$this->childRelation()}());

        $hijas = $relacion->getQuery()->whereIn(
            $relacion->getForeignKeyName(),
            $this->selectedQuery($parentQuery)->reorder()->select($relacion->getLocalKeyName()),
        );

        if ($this->excludedChildren !== []) {
            $hijas->whereKeyNot($this->excludedChildren);
        }

        // Un padre nunca es hija de sí mismo, tampoco aquí. Con una relación
        // lateral —«los del mismo equipo»— los padres seleccionados caerían
        // dentro de su propio resultado, y una acción sobre «los compañeros de
        // los marcados» los incluiría a ellos.
        if ($relacion->getRelated()::class === $parentQuery->getModel()::class) {
            $hijas->whereKeyNot($this->selectedQuery($parentQuery)->reorder()->select(
                $parentQuery->getModel()->getKeyName()
            ));
        }

        return $hijas;
    }

    /** Si el padre está marcado, en cualquiera de los dos modos de selección. */
    private function isParentSelected(Model $padre): bool
    {
        if (! method_exists($this, 'hasSelection')) {
            return false;
        }

        return $this->selectingAll
            || in_array((string) $padre->getKey(), $this->selected, true);
    }

    /**
     * Las columnas de la hija. Las declara quien monta la tabla.
     *
     * Son `Column` normales —el mismo objeto que `columns()`— y la vista pinta
     * sus celdas con `@cell` bajo el prefijo `child.`. No hay un tipo aparte
     * porque no hace falta: el índice sigue siendo la clave de todo.
     *
     * **La clave del arreglo es el índice de la columna del padre** bajo la
     * que se pinta cada una: las hijas comparten la rejilla del padre, así que
     * el correo del referido cae bajo «Correo» y su nombre bajo «Cliente».
     * Explícita y no por coincidencia de nombre, porque lo que no tiene columna
     * homónima en el padre —la fecha de alta de un referido, el correo de un
     * compañero cuando el padre no lo enseña— se habría perdido sin avisar. Una
     * columna del padre sin pareja sale en blanco en la fila hija.
     *
     *     'email' => Column::make('Correo', 'child.email'),
     *
     * Abstracta y no opcional, por lo mismo que `baseQuery()` en LDT-28: un
     * requisito que sólo se manifiesta al usarlo no es un requisito, es una
     * trampa. Sin esto, las filas hijas saldrían en blanco y en tiempo de
     * ejecución.
     *
     * @return array<string, Column>
     */
    abstract protected function childColumns(): array;

    /**
     * El nombre de la relación de la que salen las hijas.
     *
     * Una relación de Eloquent y no un closure, a propósito: `load()` sobre la
     * colección resuelve TODAS las filas abiertas en **una** consulta, y un
     * closure por padre serían N. Lo que no cabe en una relación probablemente
     * tampoco cabe en unas filas hijas.
     *
     * Vale cualquier `HasMany`, incluida una con clave local que no es la
     * primaria — que es como se declaran los compañeros de equipo:
     * `hasMany(User::class, 'team_id', 'team_id')`.
     */
    abstract protected function childRelation(): string;

    /**
     * Las columnas de la hija, en la forma que la vista consume.
     *
     * Mucho más corto que `headers()` del padre, y a propósito: la hija no se
     * ordena, no se redimensiona y no se esconde, así que de todo eso no hay
     * nada que calcular. Ancho y fijado los hereda de la columna del padre en
     * la que cae. `toHeader()` ya da el rótulo, el índice, la alineación y si
     * tiene bloque `@cell`, que es cuanto necesita.
     *
     * `array_map` con un solo arreglo conserva las claves, y son las que dicen
     * bajo qué columna del padre va cada una.
     *
     * Pública porque declarar las columnas es cosa del componente pero LEERLAS
     * es cosa de la vista — el mismo reparto que `filters()`.
     *
     * **Una clave que no es columna del padre revienta.** Compartir la rejilla
     * significa que la hija nunca tiene más columnas que el padre, y de ahí sale
     * la respuesta al desplazamiento horizontal: el scroll es el del padre, y
     * las hijas se desplazan y se fijan con sus columnas. Lo que no cabe en
     * ninguna se perdería sin aviso —la vista recorre las del padre y nunca
     * llega a esa clave—, que es el mismo silencio que LDT-9 quitó de las
     * celdas. Se descartó dejar que la hija añadiera columnas al final: la
     * cabecera del padre no tendría dónde rotularlas y el ancho de la tabla
     * cambiaría al abrir una fila.
     *
     * Una columna del padre que el usuario escondió sí vale como clave: sigue
     * declarada, y su dato reaparece al mostrarla.
     *
     * @return array<string, array<string, mixed>>
     */
    public function childHeaders(): array
    {
        $hijas = $this->childColumns();

        $delPadre = array_map(fn (Column $column): string => $column->index, $this->columns());

        if ($huerfanas = array_diff(array_keys($hijas), $delPadre)) {
            throw new LogicException(
                'childColumns() pone «'.implode('», «', $huerfanas).'» bajo una columna que el padre no declara. '
                .'La clave es el índice de la columna del padre bajo la que se pinta; las que hay son '
                .implode(', ', $delPadre).'.'
            );
        }

        return array_map(
            fn (Column $column): array => $column->toHeader(),
            $hijas,
        );
    }

    /**
     * Carga las hijas de las filas abiertas, en una sola consulta.
     *
     * `load()` sobre la colección hace un `whereIn` con todas las claves a la
     * vez. Por eso recibe la colección entera y no una fila: pedirlas fila a
     * fila serían N consultas, que es justo lo que la decisión 3 del ticket
     * descartó.
     *
     * Y si no hay nada abierto no consulta nada, igual que `resolvePinnedRow()`
     * no consulta sin clave fijada.
     *
     * Con hijas soltadas hace una segunda consulta, también una para toda la
     * página: de qué padres son. Sin ella, un padre cerrado no puede saber que
     * está en parcial. Se descartó olvidar las exclusiones al cerrar la fila:
     * la casilla diría la verdad, pero se perdería en silencio una decisión
     * del usuario, que al volver a abrir encontraría marcada la hija que soltó.
     *
     * @param  Collection<int, Model>  $rows
     */
    public function loadChildRows(Collection $rows): void
    {
        $this->parentsWithExcludedChildren = $this->excludedChildren === [] || $rows->isEmpty()
            ? []
            : $this->findParentsWithExcludedChildren($rows);

        if ($this->openChildRows === []) {
            return;
        }

        $abiertas = $rows->filter(fn (Model $row): bool => $this->isChildRowsOpen($row->getKey()));

        if ($abiertas->isEmpty()) {
            return;
        }

        $abiertas->load($this->childEagerLoads($abiertas->first()));
    }

    /**
     * La relación de las hijas y, colgando de ella, las que nombran sus columnas.
     *
     * `child.team.name` pide `referrals.team`: se carga con las hijas en la
     * misma pasada, igual que `applyEagerLoads()` hace con el padre. Sin esto,
     * cada hija consultaba su equipo al pintarse (LDT-67).
     *
     * @return array<int, string>
     */
    protected function childEagerLoads(Model $padre): array
    {
        $relacion = $this->childRelation();
        $hija = $padre->{$relacion}()->getRelated();

        $anidadas = [];

        foreach ($this->childColumns() as $column) {
            if ($camino = $column->eagerLoad($hija, 'child.')) {
                $anidadas[] = "{$relacion}.{$camino}";
            }
        }

        return [$relacion, ...array_unique($anidadas)];
    }

    /**
     * Qué filas de la página tienen alguna hija entre las soltadas.
     *
     * Una consulta sobre la tabla de las hijas, acotada a las soltadas y a los
     * padres de la página, que devuelve sólo la clave foránea. Con una relación
     * lateral la hija soltada puede ser el propio padre —comparte el
     * `team_id`—, y ahí no cuenta: un padre nunca es hija de sí mismo.
     *
     * @param  Collection<int, Model>  $rows
     * @return array<int, string>
     */
    private function findParentsWithExcludedChildren(Collection $rows): array
    {
        // La relación sin padre, como en `selectedChildQuery()` (LDT-133).
        /** @var HasMany<Model, Model> $relacion */
        $relacion = Relation::noConstraints(fn () => $rows->first()->{$this->childRelation()}());
        $foranea = $relacion->getForeignKeyName();
        $local = $relacion->getLocalKeyName();
        $hija = $relacion->getRelated();

        // `select()` y no `get($columnas)`: una relación con su propio `select`
        // —las cuentas de Personas en la app de origen traen un subselect— gana a las
        // columnas de `get()`, y la fila llegaba sin `clave` ni `foranea`. Y
        // `reorder()`, porque su orden puede nombrar una columna que aquí ya
        // no está (LDT-137).
        $soltadas = $relacion->getQuery()
            ->whereKey($this->excludedChildren)
            ->whereIn($foranea, $rows->pluck($local)->filter()->unique()->values())
            ->toBase()
            ->reorder()
            ->select([$hija->getKeyName().' as clave', $foranea.' as foranea'])
            ->get();

        $mismaClase = $hija::class === $rows->first()::class;

        return $rows
            ->filter(fn (Model $padre): bool => $soltadas->contains(
                fn (object $fila): bool => (string) $fila->foranea === (string) $padre->getAttribute($local)
                    && ! ($mismaClase && (string) $fila->clave === (string) $padre->getKey())
            ))
            ->map(fn (Model $padre): string => (string) $padre->getKey())
            ->values()
            ->all();
    }

    /**
     * Las hijas de una fila ya cargadas, o `null` si la fila está cerrada.
     *
     * `null` y colección vacía significan cosas distintas, y la vista necesita
     * las dos: cerrada no pinta nada, y abierta sin hijas pinta «no tiene» —
     * regla 9 de la casa, una acción que no hace nada tiene que decir por qué.
     * Con un solo valor para ambas, desplegar una fila sin hijas no daría ni
     * filas ni explicación.
     *
     * **Un padre nunca es hija de sí mismo.** Con una relación jerárquica
     * —referidos, subordinados— esto no pasa nunca, pero con una lateral sí:
     * «los del mismo equipo» incluye al propio, porque comparte el `team_id`
     * con el que se agrupó. Se descarta aquí y no en la relación del modelo
     * porque en un eager load la restricción se aplicaría a todos por igual, y
     * lo que hay que excluir es uno distinto por cada padre.
     *
     * La comparación mira también la clase: dos modelos distintos pueden
     * compartir el id 3 sin tener nada que ver.
     *
     * @return Collection<int, Model>|null
     */
    public function childRowsFor(Model $row): ?Collection
    {
        if (! $this->isChildRowsOpen($row->getKey())) {
            return null;
        }

        $relacion = $this->childRelation();

        // El accesor y no `getRelation()`: en la tabla siempre llega cargada
        // —`loadChildRows()` lo hizo para toda la página—, pero pedirle las
        // hijas a una fila suelta es legítimo y `getRelation()` revienta si
        // nadie la cargó. Así ese caso resuelve una consulta en vez de un error.
        $hijas = $row->relationLoaded($relacion)
            ? $row->getRelation($relacion)
            : $row->{$relacion};

        return $hijas->reject(
            fn (Model $hija): bool => $hija::class === $row::class
                && (string) $hija->getKey() === (string) $row->getKey()
        )->values();
    }
}
