<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\TestCase;

/**
 * El ancho declarado (LDT-13).
 *
 * Lo que importa no es que `width()` guarde una cadena, sino que llegue a la
 * cabecera: es `x-zygma-table` quien decide con eso si la tabla pasa a
 * `table-layout: fixed`, y una tabla sin anchos tiene que seguir comportándose
 * como antes.
 */
class ColumnWidthTest extends TestCase
{
    public function test_a_declared_width_reaches_the_header(): void
    {
        $this->assertSame('9rem', Column::make('SKU', 'sku')->width('9rem')->toHeader()['width']);
    }

    public function test_a_column_without_width_says_so(): void
    {
        $this->assertNull(Column::make('Nombre', 'name')->toHeader()['width']);
    }

    public function test_width_composes_with_the_rest(): void
    {
        $header = Column::make('Precio', 'price')->sortable()->cell()->width('8rem')->toHeader();

        $this->assertSame(
            ['index' => 'price', 'label' => 'Precio', 'sortable' => true, 'cell' => true, 'width' => '8rem', 'icon' => null, 'columnGroup' => null, 'summary' => false, 'align' => 'left', 'hidden' => false, 'resizable' => true, 'pinned' => false, 'editable' => null, 'editType' => null, 'editableIf' => null, 'sharedInRowGroup' => false, 'editorContext' => null, 'multiline' => false, 'replace' => false, 'options' => [], 'limits' => ['maxlength' => null, 'inputmode' => null, 'digits' => false], 'openOnArrival' => false],
            $header,
        );
    }
}
