<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;

/**
 * Los grupos de columnas (LDT-90): la banda sobre los encabezados y la línea
 * entre grupos. Que la banda se quede arriba al desplazar se prueba en el humo
 * del sandbox, en un navegador de verdad.
 */
class GruposDeColumnasTest extends TestCase
{
    /** @param  array<int, Column>  $columns */
    private function render(array $columns, string $props = ''): string
    {
        $fila = new User(['name' => 'Ana', 'email' => 'ana@x.test']);
        $fila->id = 7;

        return Blade::render("<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\" {$props} />", [
            'headers' => array_map(fn (Column $column): array => $column->toHeader(), $columns),
            'rows' => new LengthAwarePaginator([$fila], total: 1, perPage: 25),
        ]);
    }

    /** Sin grupos, la tabla queda como estaba: ni banda ni `<colgroup>`. */
    public function test_sin_grupos_no_hay_banda(): void
    {
        $html = $this->render([Column::make('Nombre', 'name'), Column::make('Correo', 'email')]);

        $this->assertStringNotContainsString('<tr data-banda', $html);
        $this->assertStringNotContainsString('<colgroup', $html);
        $this->assertStringNotContainsString('zygma-table-inicio-grupo', $html);
    }

    /**
     * Las columnas seguidas del mismo grupo comparten una celda de la banda;
     * las sin grupo se juntan en una vacía, que el lector de pantalla no lee.
     * La casilla de selección cuenta como una columna sin grupo.
     */
    public function test_la_banda_junta_las_columnas_seguidas_de_cada_grupo(): void
    {
        $html = $this->render([
            Column::make('Fila', 'id')->width('4rem'),
            Column::make('Nombre', 'name')->columnGroup('Contacto'),
            Column::make('Correo', 'email')->columnGroup('Contacto')->width('12rem'),
            Column::make('Banco', 'bank')->columnGroup('Cuenta')->width('10rem'),
            Column::make('Estado', 'status'),
        ], 'selectable :selected="[]"');

        preg_match('/<tr data-banda.*?<\/tr>/s', $html, $banda);
        preg_match_all('/<th colspan="(\d)"\s+(scope="colgroup"|aria-hidden="true")[^>]*>(.*?)<\/th>/s', $banda[0], $celdas, PREG_SET_ORDER);

        $this->assertSame([
            ['2', 'aria-hidden="true"', ''],
            ['2', 'scope="colgroup"', 'Contacto'],
            ['1', 'scope="colgroup"', 'Cuenta'],
            ['1', 'aria-hidden="true"', ''],
        ], array_map(fn (array $c): array => [$c[1], $c[2], trim(strip_tags($c[3]))], $celdas));

        // Los anchos, en el `<colgroup>`: con la banda primero, `table-fixed`
        // ya no los leería de los encabezados.
        $this->assertMatchesRegularExpression('/<colgroup>\s*<col style="width: 2rem">\s*<col data-columna="id"\s+style="width: 4rem"\s*>/', $html);
        $this->assertMatchesRegularExpression('/<col data-columna="name"\s*>/', $html);
    }

    /**
     * La línea marca dónde empieza cada tramo —Nombre, Banco y Estado, que es
     * donde termina Cuenta—, en la banda, el encabezado y el cuerpo.
     */
    public function test_la_linea_marca_el_inicio_de_cada_tramo(): void
    {
        $html = $this->render([
            Column::make('Fila', 'id')->width('4rem'),
            Column::make('Nombre', 'name')->columnGroup('Contacto'),
            Column::make('Correo', 'email')->columnGroup('Contacto')->width('12rem'),
            Column::make('Banco', 'bank')->columnGroup('Cuenta')->width('10rem'),
            Column::make('Estado', 'status'),
        ]);

        // Banda (3) + encabezados (3) + cuerpo (3).
        $this->assertSame(9, substr_count($html, 'zygma-table-inicio-grupo'));
        $this->assertMatchesRegularExpression('/<td data-label="Nombre"[^>]*class="[^"]*zygma-table-inicio-grupo/', $html);
        $this->assertDoesNotMatchRegularExpression('/<td data-label="Correo"[^>]*class="[^"]*zygma-table-inicio-grupo/', $html);
    }

    /**
     * Un grupo partido por lo fijo se pinta en dos celdas: la fija se fija con
     * sus columnas, y el rótulo va una sola vez, en la primera.
     */
    public function test_un_grupo_partido_por_lo_fijo_no_repite_el_rotulo(): void
    {
        $html = $this->render([
            Column::make('Nombre', 'name')->columnGroup('Contacto')->width('12rem')->pinned(),
            Column::make('Correo', 'email')->columnGroup('Contacto')->width('12rem'),
        ]);

        preg_match('/<tr data-banda.*?<\/tr>/s', $html, $banda);
        $this->assertSame(1, substr_count($banda[0], 'Contacto'));
        $this->assertMatchesRegularExpression('/scope="colgroup"\s+style="position: sticky; left: 0px;/', $banda[0]);
    }
}
