<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Filter;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

class FilterTest extends TestCase
{
    private function newQuery(): Builder
    {
        return User::query();
    }

    public function test_index_defaults_to_the_snake_cased_label(): void
    {
        $this->assertSame('rol', Filter::make('Rol')->index);
        $this->assertSame('fecha_alta', Filter::make('Fecha alta')->index);
        $this->assertSame('role', Filter::make('Rol', 'role')->index);
    }

    public function test_property_follows_the_filter_convention(): void
    {
        $this->assertSame('filterRole', Filter::make('Rol', 'role')->property());
        $this->assertSame('filterSchoolPeriod', Filter::make('Periodo', 'school_period')->property());
    }

    public function test_it_applies_the_declared_behaviour(): void
    {
        $filter = Filter::make('Email', 'email')->using(
            fn (Builder $query, $value) => $query->whereLike('email', "%{$value}%")
        );

        $query = $filter->apply($this->newQuery(), 'ana');

        $this->assertCount(1, $query->getQuery()->wheres);
        $this->assertSame(['%ana%'], $query->getBindings());
    }

    /**
     * El vacío se decide en `apply()` para que ningún closure repita el `if`.
     *
     * @return array<string, array{mixed}>
     */
    public static function emptyValues(): array
    {
        return [
            'null' => [null],
            'cadena vacía (select sin elegir)' => [''],
            'array vacío (multi-select sin elegir)' => [[]],
        ];
    }

    #[DataProvider('emptyValues')]
    public function test_it_does_not_touch_the_query_when_there_is_nothing_to_filter(mixed $value): void
    {
        $filter = Filter::make('Email', 'email')->using(
            fn (Builder $query, $value) => $query->where('email', $value)
        );

        $query = $filter->apply($this->newQuery(), $value);

        $this->assertEmpty($query->getQuery()->wheres);
    }

    public function test_it_fails_loudly_when_no_behaviour_was_declared(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('«email»');

        Filter::make('Email', 'email')->apply($this->newQuery(), 'ana');
    }

    public function test_a_filter_without_behaviour_stays_silent_while_it_has_no_value(): void
    {
        $query = Filter::make('Email', 'email')->apply($this->newQuery(), '');

        $this->assertEmpty($query->getQuery()->wheres);
    }
}
