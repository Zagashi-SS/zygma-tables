<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\TestCase;

/**
 * Tabla mínima con dos filtros, para ver que el objetivo los recoge solos.
 *
 * Como en `ApplyFiltersTest`, no extiende Component: `tableLoadingTarget()` no
 * toca nada de Livewire.
 */
class TargetTable
{
    use HasTable;

    public string $filterEmail = '';

    public array $filterRoles = [];

    protected function columns(): array
    {
        return [Column::make('Email', 'email')];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'email', 'direction' => 'asc'];
    }
}

/**
 * El objetivo del atenuado de carga (LDT-21).
 *
 * Lo que se examina no es la cadena exacta sino la promesa: que los filtros
 * entren solos —a mano se olvidan— y que la selección nunca esté dentro, que
 * es lo que hacía parpadear la tabla al marcar una casilla.
 */
class LoadingTargetTest extends TestCase
{
    public function test_it_lists_what_replaces_the_rows(): void
    {
        $objetivo = explode(',', (new TargetTable)->tableLoadingTarget());

        foreach (['search', 'quantity', 'sortBy', 'sort', 'gotoPage', 'nextPage', 'previousPage'] as $accion) {
            $this->assertContains($accion, $objetivo);
        }
    }

    public function test_it_picks_up_the_declared_filters_without_naming_them(): void
    {
        $objetivo = explode(',', (new TargetTable)->tableLoadingTarget());

        $this->assertContains('filterEmail', $objetivo);
        $this->assertContains('filterRoles', $objetivo);
    }

    public function test_it_takes_what_the_engine_cannot_know(): void
    {
        // `$status` es de `HasSoftDeletes`; el motor no lo conoce y se le pasa.
        $this->assertContains('status', explode(',', (new TargetTable)->tableLoadingTarget('status')));
    }

    public function test_the_selection_never_ends_up_in_the_target(): void
    {
        // La razón de ser del ticket: marcar una casilla no reemplaza ninguna
        // fila, así que no puede atenuar la tabla.
        $objetivo = explode(',', (new TargetTable)->tableLoadingTarget('status'));

        $this->assertNotContains('selected', $objetivo);
        $this->assertNotContains('selectingAll', $objetivo);
    }
}
