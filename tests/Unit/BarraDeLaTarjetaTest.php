<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\Livewire;

/**
 * La barra de la piel card sale de lo que la tabla declara (LDT-114).
 *
 * Es el primer test del paquete que monta un componente de Livewire: la pieza
 * le pregunta a `$this` por la búsqueda y los filtros, y fuera de un render de
 * Livewire `$this` no es la tabla. El proveedor de Livewire lo trae `TestCase`
 * desde LDT-131; la clave para firmar el estado sólo hace falta aquí.
 */
class BarraDeLaTarjetaTest extends TestCase
{
    /** Livewire firma el estado del componente, y el Laravel de Testbench no trae clave. */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
    }

    public function test_pinta_el_buscador_el_boton_las_chapas_y_el_panel(): void
    {
        Livewire::test(TablaDeTarjeta::class)
            ->set('filterCategory', '9')
            ->assertSeeHtml('wire:model.live.debounce.400ms="search"')
            ->assertSeeHtml('showFilters = ! showFilters')
            // El punto del botón: hay un filtro puesto.
            ->assertSeeHtml('size-1.5 rounded-full bg-primary-500')
            // La chapa, con el nombre de la opción y no su id.
            ->assertSee(['Categoría:', 'Limpieza'])
            // El panel, con el control que el filtro declara enlazado a su propiedad.
            ->assertSeeHtml('zygma-table-filtros')
            ->assertSeeHtml("entangle('filterCategory')")
            // Y lo propio de la vista, en sus dos huecos.
            ->assertSee(['lo-propio', 'accion-propia']);
    }

    /** Sin nada que buscar ni filtrar, ni campo ni botón: no harían nada. */
    public function test_sin_busqueda_ni_filtros_no_pinta_ni_el_campo_ni_el_boton(): void
    {
        Livewire::test(TablaDeTarjetaSinNada::class)
            ->assertDontSeeHtml('type="search"')
            ->assertDontSeeHtml('showFilters = ! showFilters')
            ->assertDontSeeHtml('zygma-table-filtros')
            ->assertSee('lo-propio');
    }
}

class TablaDeTarjeta extends Component
{
    use HasTable;

    public string $filterCategory = '';

    public function render(): string
    {
        return <<<'BLADE'
            <div x-data="{ showFilters: false }">
                <x-ui.table-card.controls>
                    <span>lo-propio</span>
                    <x-slot:actions><span>accion-propia</span></x-slot:actions>
                </x-ui.table-card.controls>
            </div>
            BLADE;
    }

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
            Filter::make('Categoría', 'category')
                ->select(['7' => 'Papelería', '9' => 'Limpieza'])
                ->using(fn (Builder $q, string $v) => $q->where('category_id', $v)),
        ];
    }
}

class TablaDeTarjetaSinNada extends TablaDeTarjeta
{
    protected function columns(): array
    {
        return [Column::make('Nombre', 'name')];
    }

    protected function filters(): array
    {
        return [];
    }
}
