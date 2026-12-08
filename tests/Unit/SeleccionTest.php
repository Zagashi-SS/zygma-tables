<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Concerns\HasSelection;
use PHPUnit\Framework\TestCase;

/**
 * Lo que `HasSelection` hace con las claves, sin tabla ni base de datos.
 */
class SeleccionTest extends TestCase
{
    /** Quitar una fila no deja su clave colgada en la selección (LDT-86). */
    public function test_deselect_saca_las_claves_y_deja_las_demas(): void
    {
        $tabla = new class
        {
            use HasSelection;
        };
        $tabla->selected = ['1', '2', '3'];

        $tabla->deselect(2);
        $this->assertSame(['1', '3'], $tabla->selected);

        $tabla->deselect(['1', 'no-esta']);
        $this->assertSame(['3'], $tabla->selected);
    }
}
