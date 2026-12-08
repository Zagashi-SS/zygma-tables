<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

/**
 * La columna de acciones va al final, se declare donde se declare, y se queda fija a la derecha (LDT-56).
 *
 * El motor la coloca para que ninguna tabla dependa de acordarse, y también
 * detrás del orden que el usuario haya elegido para el resto.
 */
class AccionesAlFinalTest extends TestCase
{
    public function test_la_columna_de_acciones_va_al_final_aunque_se_declare_primero(): void
    {
        $this->assertSame(['name', 'email', 'action'], $this->orden(new TablaConAccionesDelante));
    }

    public function test_el_orden_del_usuario_no_la_saca_del_final(): void
    {
        $tabla = new TablaConAccionesDelante;
        $tabla->columnOrder = ['email', 'action', 'name'];

        $this->assertSame(['email', 'name', 'action'], $this->orden($tabla));
    }

    /** Se queda pegada a la derecha, en la cabecera y en cada celda, para no perderla al desplazarse. */
    public function test_la_columna_de_acciones_se_queda_fija_a_la_derecha(): void
    {
        $html = Blade::render(
            "<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\">\n@cell('action', \$row)\n<b>acciones</b>\n@endcell\n</x-zygma-table>",
            [
                'headers' => [Column::make('Nombre', 'name')->toHeader(), Column::action('Acciones')->toHeader()],
                'rows' => collect([(object) ['id' => 1, 'name' => 'Laura']]),
            ],
        );

        $this->assertSame(2, substr_count($html, 'position: sticky; right: 0;'));
        $this->assertSame(1, substr_count($html, 'right: 0; z-index: 2; background-color: inherit;'), 'Solo la celda hereda el fondo de su fila; la cabecera conserva el de la piel.');
    }

    /** @return list<string> */
    private function orden(TablaConAccionesDelante $tabla): array
    {
        return array_column($tabla->cabeceras(), 'index');
    }
}

class TablaConAccionesDelante
{
    use HasTable;

    /** `headers()` es protegido; el test necesita el orden resuelto. */
    public function cabeceras(): array
    {
        return $this->headers();
    }

    protected function columns(): array
    {
        return [
            Column::action('Acciones'),
            Column::make('Nombre', 'name'),
            Column::make('Correo', 'email'),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }
}
