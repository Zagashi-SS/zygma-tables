<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Tabla mínima de prueba: sólo lo que `applyFilters()` necesita ver.
 *
 * No extiende Component a propósito — `applyFilters()` no toca nada de
 * Livewire, y montar un componente sólo para esto escondería qué se prueba.
 */
class FakeTable
{
    use HasTable;

    public string $filterEmail = '';

    public array $filterRoles = [];

    /** @var array<int, Filter> */
    public array $declaredFilters = [];

    public function run(Builder $query): Builder
    {
        return $this->applyFilters($query);
    }

    protected function columns(): array
    {
        return [Column::make('Email', 'email')];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'email', 'direction' => 'asc'];
    }

    protected function filters(): array
    {
        return $this->declaredFilters;
    }
}

class UndeclaredPropertyTable extends FakeTable
{
    protected function filters(): array
    {
        return [Filter::make('Plantel', 'campus')->using(fn (Builder $q, $v) => $q->where('campus_id', $v))];
    }
}

class ApplyFiltersTest extends TestCase
{
    private function table(Filter ...$filters): FakeTable
    {
        $table = new FakeTable;
        $table->declaredFilters = $filters;

        return $table;
    }

    public function test_a_table_without_filters_leaves_the_query_untouched(): void
    {
        $query = $this->table()->run(User::query());

        $this->assertEmpty($query->getQuery()->wheres);
    }

    public function test_it_reads_the_value_from_the_conventional_property(): void
    {
        $table = $this->table(
            Filter::make('Email', 'email')->using(
                fn (Builder $q, $v) => $q->whereLike('email', "%{$v}%")
            )
        );
        $table->filterEmail = 'ana';

        $query = $table->run(User::query());

        $this->assertSame(['%ana%'], $query->getBindings());
    }

    public function test_an_untouched_filter_does_not_narrow_the_query(): void
    {
        $table = $this->table(
            Filter::make('Email', 'email')->using(fn (Builder $q, $v) => $q->where('email', $v))
        );

        $query = $table->run(User::query());

        $this->assertEmpty($query->getQuery()->wheres);
    }

    public function test_filters_accumulate_on_the_same_query(): void
    {
        $table = $this->table(
            Filter::make('Email', 'email')->using(fn (Builder $q, $v) => $q->where('email', $v)),
            Filter::make('Roles', 'roles')->using(fn (Builder $q, $v) => $q->whereIn('id', $v)),
        );
        $table->filterEmail = 'ana@example.com';
        $table->filterRoles = [1, 2];

        $query = $table->run(User::query());

        $this->assertCount(2, $query->getQuery()->wheres);
        $this->assertSame(['ana@example.com', 1, 2], $query->getBindings());
    }

    public function test_it_counts_only_the_filters_that_have_a_value(): void
    {
        $table = $this->table();

        $this->assertSame(0, $table->activeFilterCount());

        $table->filterEmail = 'ana';
        $this->assertSame(1, $table->activeFilterCount());

        $table->filterRoles = [1, 2];
        $this->assertSame(2, $table->activeFilterCount());

        // Un multi-select vaciado vuelve a contar como inactivo.
        $table->filterRoles = [];
        $this->assertSame(1, $table->activeFilterCount());
    }

    public function test_it_fails_loudly_when_the_property_is_missing(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('$filterCampus');

        (new UndeclaredPropertyTable)->run(User::query());
    }
}
