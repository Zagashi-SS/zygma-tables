<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\TestCase;
use Livewire\Component;

class TablaConFiltroPorDefecto extends Component
{
    use HasTable;

    public string $filterStatus = 'activo';

    protected function columns(): array
    {
        return [Column::make('Nombre', 'name')];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }
}

/**
 * Un filtro que llega en `null` vuelve a su valor por defecto (LDT-100): es lo
 * que deja un select de la app al limpiarlo.
 */
class FiltroEnNullTest extends TestCase
{
    /**
     * Lo que hace Livewire con un `null` en una propiedad `string`: la deja sin
     * inicializar, y después llama al gancho. Sin él, leerla revienta.
     */
    public function test_vuelve_al_valor_que_declara_la_clase(): void
    {
        $tabla = new TablaConFiltroPorDefecto;
        $tabla->filterStatus = 'baja';
        unset($tabla->filterStatus);

        $tabla->updatedHasTable('filterStatus', null);

        $this->assertSame('activo', $tabla->filterStatus);
    }

    /** Cualquier otro valor, o una propiedad que no es un filtro, se quedan como llegan. */
    public function test_no_toca_lo_demas(): void
    {
        $tabla = new TablaConFiltroPorDefecto;
        $tabla->filterStatus = 'baja';

        $tabla->updatedHasTable('filterStatus', 'baja');
        $tabla->updatedHasTable('search', null);

        $this->assertSame('baja', $tabla->filterStatus);
    }
}
