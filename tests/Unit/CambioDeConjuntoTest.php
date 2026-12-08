<?php

namespace Zygma\Tables\Tests\Unit;

use Closure;
use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasSelection;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Una tabla que selecciona, con un filtro y una columna buscable. Componente de
 * Livewire y no clase suelta: quitar un filtro es su `reset()`.
 */
class TablaQueSelecciona extends Component
{
    use HasSelection, HasTable;

    public string $filterBrand = '';

    protected function columns(): array
    {
        return [Column::make('Nombre', 'name')->searchable()];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    protected function filters(): array
    {
        return [
            Filter::make('Marca', 'brand')
                ->select(['Bosch' => 'Bosch'])
                ->using(fn (Builder $q, string $v) => $q->where('brand', $v)),
        ];
    }
}

/**
 * Lo que cambia el conjunto desde el servidor suelta la selección, igual que lo
 * que llega del navegador por `updating()` (LDT-136).
 *
 * Quitar un filtro con su chapa no pasaba por ese hook: con «todas las que
 * coinciden», la selección seguía viva y una exportación salía sobre la tabla
 * entera, sin filtrar.
 */
class CambioDeConjuntoTest extends TestCase
{
    /** @return array<string, array{Closure(TablaQueSelecciona): void}> */
    public static function cambiosDeConjunto(): array
    {
        return [
            'quitar un filtro' => [fn (TablaQueSelecciona $t) => $t->clearFilter('filterBrand')],
            'limpiar los filtros' => [fn (TablaQueSelecciona $t) => $t->clearFilters()],
            'cambiar el ámbito de búsqueda' => [fn (TablaQueSelecciona $t) => $t->toggleSearchScope('name')],
            'buscar otra vez en todas' => [fn (TablaQueSelecciona $t) => $t->clearSearchScope()],
        ];
    }

    #[DataProvider('cambiosDeConjunto')]
    public function test_cambiar_el_conjunto_desde_el_servidor_suelta_la_seleccion(Closure $cambio): void
    {
        $tabla = new TablaQueSelecciona;
        $tabla->filterBrand = 'Bosch';
        $tabla->search = 'taladro';
        $tabla->selected = ['1', '2'];
        $tabla->selectingAll = true;

        $cambio($tabla);

        $this->assertSame([], $tabla->selected);
        $this->assertFalse($tabla->selectingAll);
    }
}
