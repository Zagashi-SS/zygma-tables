<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tabla mínima para `applySort()`, con una columna cuyo índice no coincide con
 * su columna de base de datos: `perfil` es lo que la vista nombra, y
 * `profile_id` lo que sabe ordenar la consulta.
 *
 * Esa traducción es la mitad de LDT-2 que ninguna tabla de la app ejercía —
 * todas ordenan por su propio índice—, así que sin esto nadie se enteraba si
 * `sortColumn()` dejaba de aplicarse.
 */
class SortableTable
{
    use HasTable;

    public function run(Builder $query): Builder
    {
        return $this->applySort($query);
    }

    protected function columns(): array
    {
        return [
            Column::make('Nombre', 'name')->sortable(),
            Column::make('Perfil', 'perfil')->sortable('profile_id'),
            // Para comprobar que ordenar por la clave no la repite al desempatar.
            Column::make('ID', 'id')->sortable(),
            // Sin `sortable()`: su cabecera no pinta botón, pero `sortBy()` sí
            // es alcanzable desde el payload.
            Column::make('Notas', 'notas'),
            // La cuarta ordenable: sin ella, un test del corte en tres se apoya
            // sin querer en la deduplicación y aprueba con el corte quitado.
            Column::make('Email', 'email')->sortable(),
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

class ApplySortTest extends TestCase
{
    /** El orden pedido: el último siempre es el desempate por clave. */
    private function orders(Builder $query): array
    {
        $orders = $query->getQuery()->orders;
        array_pop($orders);

        return $orders;
    }

    private function todosLosOrdenes(Builder $query): array
    {
        return $query->getQuery()->orders;
    }

    public function test_it_sorts_by_the_index_when_no_column_was_declared(): void
    {
        $table = new SortableTable;
        $table->sort = ['column' => 'name', 'direction' => 'desc'];

        $this->assertSame(
            [['column' => 'name', 'direction' => 'desc']],
            $this->orders($table->run(User::query()))
        );
    }

    public function test_it_translates_the_index_into_the_declared_database_column(): void
    {
        $table = new SortableTable;
        $table->sort = ['column' => 'perfil', 'direction' => 'asc'];

        $this->assertSame(
            [['column' => 'profile_id', 'direction' => 'asc']],
            $this->orders($table->run(User::query()))
        );
    }

    /**
     * Un criterio inventado se descarta entero, dirección incluida: antes se
     * quedaba con su `desc` y lo aplicaba a la columna por defecto, que es
     * tomar la mitad de una instrucción que no valía.
     */
    public function test_an_unknown_index_falls_back_to_the_default_sort(): void
    {
        $table = new SortableTable;
        $table->sort = [['column' => 'inventada', 'direction' => 'desc']];

        $this->assertSame(
            [['column' => 'name', 'direction' => 'asc']],
            $this->orders($table->run(User::query()))
        );
    }

    // ── Orden anidado (LDT-11) ─────────────────────────────────────────────

    /** El caso que motivó el ticket: «por perfil, y dentro de cada uno por nombre». */
    public function test_it_chains_several_criteria_in_order_of_priority(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'perfil', 'direction' => 'desc'],
            ['column' => 'name', 'direction' => 'asc'],
        ];

        $this->assertSame(
            [
                ['column' => 'profile_id', 'direction' => 'desc'],
                ['column' => 'name', 'direction' => 'asc'],
            ],
            $this->orders($table->run(User::query()))
        );
    }

    /**
     * Un criterio malo se lleva por delante sólo a sí mismo.
     *
     * Con un criterio, descartarlo y caer al default era lo mismo. Con una
     * lista no: tumbar el orden entero significaría que un índice inventado
     * desde el navegador borra los criterios que sí valían.
     */
    public function test_an_unknown_criterion_does_not_take_the_valid_ones_with_it(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'inventada', 'direction' => 'desc'],
            ['column' => 'name', 'direction' => 'desc'],
        ];

        $this->assertSame(
            [['column' => 'name', 'direction' => 'desc']],
            $this->orders($table->run(User::query()))
        );
    }

    /** Tres criterios, y el cuarto sobra. */
    public function test_it_stops_at_three_criteria(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'perfil', 'direction' => 'asc'],
            ['column' => 'name', 'direction' => 'asc'],
            ['column' => 'id', 'direction' => 'asc'],
            ['column' => 'email', 'direction' => 'asc'],
        ];

        // Cuatro columnas distintas y todas ordenables: lo único que puede
        // dejarlas en tres es el corte. El desempate no cuenta, porque `id` ya
        // ordena y entonces no se añade.
        $this->assertSame(
            [
                ['column' => 'profile_id', 'direction' => 'asc'],
                ['column' => 'name', 'direction' => 'asc'],
                ['column' => 'id', 'direction' => 'asc'],
            ],
            $this->todosLosOrdenes($table->run(User::query()))
        );
    }

    /** Ordenar dos veces por lo mismo no significa nada: gana la primera. */
    public function test_a_repeated_column_keeps_its_highest_priority(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'name', 'direction' => 'asc'],
            ['column' => 'perfil', 'direction' => 'asc'],
            ['column' => 'name', 'direction' => 'desc'],
        ];

        $this->assertSame(
            [
                ['column' => 'name', 'direction' => 'asc'],
                ['column' => 'profile_id', 'direction' => 'asc'],
            ],
            $this->orders($table->run(User::query()))
        );
    }

    /** Una dirección inventada cae en `asc` en vez de llegar al SQL. */
    public function test_an_invented_direction_falls_back_to_asc(): void
    {
        $table = new SortableTable;
        $table->sort = [['column' => 'name', 'direction' => 'DROP TABLE users']];

        $this->assertSame(
            [['column' => 'name', 'direction' => 'asc']],
            $this->orders($table->run(User::query()))
        );
    }

    /**
     * La forma vieja sigue valiendo. `defaultSort()` lo escribe quien monta la
     * tabla, y este paquete va a acabar en proyectos con tablas ya escritas.
     */
    public function test_the_old_single_criterion_shape_still_works(): void
    {
        $table = new SortableTable;
        $table->sort = ['column' => 'perfil', 'direction' => 'desc'];

        $this->assertSame(
            [['column' => 'profile_id', 'direction' => 'desc']],
            $this->orders($table->run(User::query()))
        );
    }

    /** El desempate no se repite si la clave ya ordena, esté donde esté. */
    public function test_the_tiebreaker_is_skipped_when_the_key_sorts_first(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'id', 'direction' => 'asc'],
            ['column' => 'name', 'direction' => 'asc'],
        ];

        $this->assertSame(
            [
                ['column' => 'id', 'direction' => 'asc'],
                ['column' => 'name', 'direction' => 'asc'],
            ],
            $this->todosLosOrdenes($table->run(User::query()))
        );
    }

    /** Una columna sin `sortable()` no ordena ni llegando por el payload. */
    public function test_a_column_that_is_not_sortable_never_reaches_the_query(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'notas', 'direction' => 'desc'],
            ['column' => 'name', 'direction' => 'desc'],
        ];

        $this->assertSame(
            [['column' => 'name', 'direction' => 'desc']],
            $this->orders($table->run(User::query()))
        );
    }

    // ── sortBy() ──────────────────────────────────────────────────────────

    public function test_a_plain_sort_replaces_the_whole_order(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'perfil', 'direction' => 'asc'],
            ['column' => 'name', 'direction' => 'asc'],
        ];

        $table->sortBy('id');

        $this->assertSame([['column' => 'id', 'direction' => 'asc']], $table->sort);
    }

    public function test_appending_adds_a_second_criterion_at_the_end(): void
    {
        $table = new SortableTable;
        $table->sort = [['column' => 'perfil', 'direction' => 'asc']];

        $table->sortBy('name', append: true);

        $this->assertSame(
            [
                ['column' => 'perfil', 'direction' => 'asc'],
                ['column' => 'name', 'direction' => 'asc'],
            ],
            $table->sort
        );
    }

    /** Volver a pulsar una columna le da la vuelta donde esté, no la duplica. */
    public function test_appending_a_column_already_in_the_chain_flips_it_in_place(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'perfil', 'direction' => 'asc'],
            ['column' => 'name', 'direction' => 'asc'],
        ];

        $table->sortBy('perfil', append: true);

        $this->assertSame(
            [
                ['column' => 'perfil', 'direction' => 'desc'],
                ['column' => 'name', 'direction' => 'asc'],
            ],
            $table->sort
        );
    }

    /** Y el clic simple sobre la que ya ordena la invierte, como siempre. */
    public function test_sorting_again_by_the_same_column_flips_the_direction(): void
    {
        $table = new SortableTable;
        $table->sort = [['column' => 'name', 'direction' => 'asc']];

        $table->sortBy('name');

        $this->assertSame([['column' => 'name', 'direction' => 'desc']], $table->sort);
    }

    /**
     * El índice llega del navegador. Una columna que no existe o que no declara
     * `sortable()` no ordena: el botón no se pinta, pero el método es
     * alcanzable desde el payload.
     */
    public function test_an_unknown_or_unsortable_index_changes_nothing(): void
    {
        $table = new SortableTable;
        $table->sort = [['column' => 'name', 'direction' => 'asc']];

        $table->sortBy('inventada');
        $table->sortBy('inventada', append: true);
        $table->sortBy('notas');
        $table->sortBy('notas', append: true);

        $this->assertSame([['column' => 'name', 'direction' => 'asc']], $table->sort);
    }

    public function test_appending_stops_at_three(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'perfil', 'direction' => 'asc'],
            ['column' => 'name', 'direction' => 'asc'],
            ['column' => 'id', 'direction' => 'asc'],
        ];

        // Una cuarta distinta, no una de las que ya están: añadir una repetida
        // la invierte en su sitio y el conteo saldría bien sin corte alguno.
        $table->sortBy('email', append: true);

        $this->assertSame(
            [
                ['column' => 'perfil', 'direction' => 'asc'],
                ['column' => 'name', 'direction' => 'asc'],
                ['column' => 'id', 'direction' => 'asc'],
            ],
            $table->sort
        );
    }

    // ── Operar la cadena desde la chapa ───────────────────────────────────

    public function test_removing_a_criterion_leaves_the_rest_in_order(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'perfil', 'direction' => 'desc'],
            ['column' => 'name', 'direction' => 'asc'],
            ['column' => 'id', 'direction' => 'asc'],
        ];

        $table->removeSort('name');

        $this->assertSame(
            [
                ['column' => 'perfil', 'direction' => 'desc'],
                ['column' => 'id', 'direction' => 'asc'],
            ],
            $table->sort
        );
    }

    /**
     * Quitar el último no deja la tabla sin orden: `applySort()` cae al
     * declarado. Una tabla sin orden ninguno pagina mal —ver el desempate—, así
     * que quedarse a cero no es un estado que pueda existir.
     */
    public function test_removing_the_last_criterion_falls_back_to_the_default(): void
    {
        $table = new SortableTable;
        $table->sort = [['column' => 'perfil', 'direction' => 'desc']];

        $table->removeSort('perfil');

        $this->assertSame([], $table->sort);
        $this->assertSame(
            [['column' => 'name', 'direction' => 'asc']],
            $this->orders($table->run(User::query()))
        );
    }

    public function test_resetting_returns_to_the_declared_order(): void
    {
        $table = new SortableTable;
        $table->sort = [
            ['column' => 'perfil', 'direction' => 'desc'],
            ['column' => 'id', 'direction' => 'asc'],
        ];

        $table->resetSort();

        $this->assertSame([['column' => 'name', 'direction' => 'asc']], $table->sort);
    }

    /** La chapa sólo aparece cuando hay algo que el usuario decidió. */
    public function test_the_default_order_does_not_count_as_customized(): void
    {
        $table = new SortableTable;

        // Tal cual lo declara `defaultSort()`, en su forma vieja.
        $table->sort = ['column' => 'name', 'direction' => 'asc'];
        $this->assertFalse($table->sortIsCustomized());

        // Y normalizado, que es como lo deja `mountHasTable()`.
        $table->sort = [['column' => 'name', 'direction' => 'asc']];
        $this->assertFalse($table->sortIsCustomized());

        $table->sort = [['column' => 'name', 'direction' => 'desc']];
        $this->assertTrue($table->sortIsCustomized());

        $table->sort = [
            ['column' => 'name', 'direction' => 'asc'],
            ['column' => 'perfil', 'direction' => 'asc'],
        ];
        $this->assertTrue($table->sortIsCustomized());
    }

    public function test_it_always_ends_with_a_stable_tiebreaker(): void
    {
        $table = new SortableTable;
        $table->sort = ['column' => 'name', 'direction' => 'desc'];

        // Sin esto, dos filas con el mismo `name` pueden salir en distinto
        // orden en cada consulta, y al paginar una se repite y otra se pierde.
        $ordenes = $this->todosLosOrdenes($table->run(User::query()));

        $this->assertSame(['column' => 'users.id', 'direction' => 'asc'], end($ordenes));
    }

    public function test_it_does_not_repeat_the_key_when_sorting_by_it(): void
    {
        $table = new SortableTable;
        $table->sort = ['column' => 'id', 'direction' => 'asc'];

        $this->assertCount(1, $this->todosLosOrdenes($table->run(User::query())));
    }
}
