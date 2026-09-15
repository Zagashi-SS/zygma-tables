<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

/**
 * Que `columns()` mande sobre la vista, y no al revés (LDT-9).
 *
 * Antes de esto, quitar la columna del componente y quitar el bloque `@cell`
 * de la vista producían exactamente lo mismo: una celda que no se pinta, sin
 * un aviso ni un test rojo. Estas cuatro pruebas son las que impiden volver
 * a ese estado.
 */
class CellTest extends TestCase
{
    /**
     * Los saltos de línea no son estética: Blade sólo reconoce una directiva
     * cuando la `@` no viene pegada a un carácter de palabra, así que un
     * `x@endcell` en una sola línea se compilaría como texto plano.
     *
     * @param  array<int, Column>  $columns
     */
    private function render(array $columns, string $cells): string
    {
        return Blade::render(
            "<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\">\n{$cells}\n</x-zygma-table>",
            [
                'headers' => array_map(fn (Column $column): array => $column->toHeader(), $columns),
                'rows' => collect([(object) ['status' => 'activo']]),
            ],
        );
    }

    public function test_a_declared_cell_is_painted_by_the_view(): void
    {
        $html = $this->render(
            [Column::make('Estado', 'status')->cell()],
            "@cell('status', \$row)\n<b>{{ \$row->status }}</b>\n@endcell",
        );

        $this->assertStringContainsString('<b>activo</b>', $html);
    }

    public function test_a_column_without_cell_is_painted_as_plain_text(): void
    {
        $html = $this->render([Column::make('Estado', 'status')], '');

        $this->assertStringContainsString('activo', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function test_a_declared_cell_without_its_block_fails(): void
    {
        // El `LogicException` del guard llega envuelto: Blade convierte en
        // `ViewException` cualquier error de una vista, para poder añadirle
        // qué vista lo lanzó.
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('La columna «status» declara ->cell()');

        $this->render([Column::make('Estado', 'status')->cell()], '');
    }

    public function test_a_block_without_its_column_fails(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('El bloque @cell «inventado»');

        $this->render(
            [Column::make('Estado', 'status')->cell()],
            "@cell('status', \$row)\nx\n@endcell\n@cell('inventado', \$row)\ny\n@endcell",
        );
    }
}
