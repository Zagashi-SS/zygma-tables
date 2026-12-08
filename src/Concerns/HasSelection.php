<?php

declare(strict_types=1);

namespace Zygma\Tables\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Selección de filas para acciones masivas (LDT-4).
 *
 * Dos modos, y la diferencia es la que hace útil la feature:
 *
 * · **Por fila** — `$selected` guarda claves. Marcas lo que quieras, cambias de
 *   página y sigue marcado, porque el estado vive en el componente.
 * · **Todo lo que coincide** — `$selectingAll` no guarda nada: dice «lo que
 *   cumpla la búsqueda y los filtros de ahora». Es lo que permite actuar sobre
 *   4.312 registros sin traerlos a memoria ni mandar 4.312 identificadores al
 *   navegador.
 *
 * La acción no pregunta en qué modo está: pide `selectedQuery()` y recibe una
 * consulta, sean tres filas o todas.
 *
 * Vive en el núcleo porque es comportamiento —Laravel, PHP y Livewire, nada
 * más—. Los botones y lo que hace cada acción son de la app.
 */
trait HasSelection
{
    /** @var array<int, string> */
    public array $selected = [];

    /** Si la selección es «todo lo que cumple los filtros de ahora». */
    public bool $selectingAll = false;

    /** Marca o desmarca las filas de la página que se está viendo. */
    public function togglePageSelection(array $keys): void
    {
        $enPagina = array_map(strval(...), $keys);

        $this->selected = array_intersect($this->selected, $enPagina) === $enPagina
            ? array_values(array_diff($this->selected, $enPagina))
            : array_values(array_unique([...$this->selected, ...$enPagina]));

        // Marcar a mano deja de significar «todo lo que coincide»: a partir de
        // aquí la selección vuelve a ser la lista que se ve.
        $this->selectingAll = false;
    }

    /** Pasa de «los de esta página» a «todos los que cumplen los filtros». */
    public function selectAllMatching(): void
    {
        $this->selectingAll = true;
    }

    /**
     * Marcar una fila a mano vuelve a la selección explícita.
     *
     * Sin esto, `$selected` y `$selectingAll` podrían decir cosas distintas a
     * la vez y la acción actuaría sobre el conjunto equivocado.
     */
    public function updatedSelected(): void
    {
        $this->selectingAll = false;
    }

    /**
     * Saca filas de la selección: las que se acaban de quitar, para que su
     * clave no se quede colgada contando en `selectedCount()` (LDT-86).
     *
     * @param  string|int|array<int, string|int>  $keys
     */
    public function deselect(string|int|array $keys): void
    {
        $this->selected = array_values(array_diff($this->selected, array_map(strval(...), (array) $keys)));
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectingAll = false;
    }

    /**
     * Cuántas filas hay seleccionadas.
     *
     * Con `selectingAll` es una consulta de conteo, no un `count()` sobre un
     * array: el conjunto puede ser de miles y nunca se materializa.
     */
    public function selectedCount(Builder $query): int
    {
        return $this->selectingAll ? $query->toBase()->getCountForPagination() : count($this->selected);
    }

    /**
     * La consulta de lo seleccionado, para que la acción haga lo suyo.
     *
     * `$query` es la consulta ya filtrada. Sin selección devuelve una que no
     * encuentra nada: es más seguro que devolverla entera, porque una acción
     * masiva sobre «nada» no debe convertirse en una sobre «todo».
     */
    public function selectedQuery(Builder $query): Builder
    {
        if ($this->selectingAll) {
            return $query->reorder();
        }

        if ($this->selected === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->reorder()->whereKey($this->selected);
    }

    /** @return Collection<int, Model> */
    public function selectedModels(Builder $query): Collection
    {
        return $this->selectedQuery($query)->get();
    }

    public function hasSelection(): bool
    {
        return $this->selectingAll || $this->selected !== [];
    }
}
