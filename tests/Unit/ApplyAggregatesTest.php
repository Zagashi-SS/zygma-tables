<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\Fixtures\Role;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Tabla mínima para los agregados de LDT-3.
 *
 * `usuarios` prueba lo que de verdad importa: el índice no se llama como la
 * relación, así que si el alias dejara de ser el índice, ni `data_get()` ni el
 * orden encontrarían la columna.
 */
class AggregatedTable
{
    use HasTable;

    public function run(Builder $query): Builder
    {
        return $this->applyTable($query);
    }

    protected function columns(): array
    {
        return [
            Column::make('Nombre', 'name')->sortable(),
            Column::make('Usuarios', 'usuarios')->counts('users')->sortable(),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    protected function filters(): array
    {
        return [];
    }
}

/** Los tres agregados sobre las relaciones de `User`, para leer el SQL. */
class ThreeAggregatesTable
{
    use HasTable;

    public function run(Builder $query): Builder
    {
        return $this->applyTable($query);
    }

    protected function columns(): array
    {
        return [
            Column::make('Roles', 'roles')->counts(),
            Column::make('Orden', 'orden_total')->sums('permissions', 'id'),
            Column::make('Promedio', 'orden_medio')->avgs('permissions', 'id'),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    protected function filters(): array
    {
        return [];
    }
}

class ApplyAggregatesTest extends TestCase
{
    // El último test crea roles y usuarios: los demás sólo leen el SQL, pero
    // sin esto la segunda corrida choca con el nombre de rol duplicado.
    use RefreshDatabase;

    public function test_the_aggregate_is_aliased_to_the_column_index(): void
    {
        $sql = (new AggregatedTable)->run(Role::query())->toSql();

        // El alias es el índice, no el `users_count` que generaría Laravel.
        $this->assertStringContainsString('as "usuarios"', $sql);
        $this->assertStringNotContainsString('users_count', $sql);
    }

    public function test_sorting_by_an_aggregated_column_uses_that_alias(): void
    {
        $table = new AggregatedTable;
        $table->sort = ['column' => 'usuarios', 'direction' => 'desc'];

        // El segundo orden es el desempate por clave, que va siempre.
        $this->assertSame(
            ['column' => 'usuarios', 'direction' => 'desc'],
            $table->run(Role::query())->getQuery()->orders[0],
        );
    }

    public function test_a_count_without_a_relation_derives_it_from_the_index(): void
    {
        $sql = (new ThreeAggregatesTable)->run(User::query())->toSql();

        $this->assertStringContainsString('count(*)', $sql);
        $this->assertStringContainsString('as "roles"', $sql);
    }

    public function test_sums_and_avgs_declare_their_own_function_and_column(): void
    {
        $sql = (new ThreeAggregatesTable)->run(User::query())->toSql();

        $this->assertStringContainsString('as "orden_total"', $sql);
        $this->assertStringContainsString('as "orden_medio"', $sql);
        $this->assertMatchesRegularExpression('/sum\(.*?\).*?as "orden_total"/s', $sql);
        $this->assertMatchesRegularExpression('/avg\(.*?\).*?as "orden_medio"/s', $sql);
    }

    public function test_a_column_without_an_aggregate_adds_nothing(): void
    {
        $plain = Role::query();
        Column::make('Nombre', 'name')->sortable()->applyAggregate($plain);

        $this->assertSame(Role::query()->toSql(), $plain->toSql());
    }

    public function test_the_count_is_readable_from_the_row_and_orders_it(): void
    {
        $sinUsuarios = Role::create(['name' => 'sin-usuarios']);
        $conUsuarios = Role::create(['name' => 'con-usuarios']);

        // Dos filas colgando del mismo rol. En el sandbox esto era
        // `assignRole()` de Spatie sobre una pivote polimórfica; aquí es una
        // clave foránea, porque lo que se comprueba —que `counts()` emita el
        // `withCount` y que el valor llegue a la fila— no depende de cómo esté
        // montada la relación por dentro.
        User::create(['name' => 'uno', 'role_id' => $conUsuarios->id]);
        User::create(['name' => 'dos', 'role_id' => $conUsuarios->id]);

        $table = new AggregatedTable;
        $table->sort = ['column' => 'usuarios', 'direction' => 'desc'];

        $roles = $table->run(Role::query()->whereIn('id', [$sinUsuarios->id, $conUsuarios->id]))->get();

        // La fila trae el valor bajo el índice, que es lo que imprime la vista.
        $this->assertSame(2, (int) $roles->first()->usuarios);
        $this->assertSame($conUsuarios->id, $roles->first()->id);
        $this->assertSame(0, (int) $roles->last()->usuarios);
    }
}
