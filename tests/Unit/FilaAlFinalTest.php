<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

/**
 * El hueco `append`: una fila más al final del cuerpo (LDT-77).
 *
 * Es donde una captura pone su botón de agregar fila, justo debajo de la
 * última. Lo que importa es dónde sale y que salga también vacía.
 */
class FilaAlFinalTest extends TestCase
{
    /** @param  list<object>  $filas */
    private function render(array $filas, bool $conHueco = true): string
    {
        $hueco = $conHueco ? '<x-slot:append><button>Agregar fila</button></x-slot:append>' : '';

        return Blade::render("<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\">{$hueco}</x-zygma-table>", [
            'headers' => [Column::make('Nombre', 'name')->toHeader()],
            'rows' => collect($filas),
        ]);
    }

    public function test_sale_al_final_del_cuerpo_y_a_todo_lo_ancho(): void
    {
        $html = $this->render([(object) ['name' => 'Ana'], (object) ['name' => 'Beto']]);

        $this->assertMatchesRegularExpression('/Beto.*<tr data-append[^>]*>\s*<td colspan="1"[^>]*>\s*<button>Agregar fila<\/button>.*<\/tbody>/s', $html);
    }

    /** Con la tabla vacía es cuando más falta hace: la primera fila se agrega desde ahí. */
    public function test_sale_tambien_con_la_tabla_vacia(): void
    {
        $html = $this->render([]);

        $this->assertStringContainsString(__('zygma-tables::table.empty'), $html);
        $this->assertStringContainsString('<button>Agregar fila</button>', $html);
        // Y la fila del aviso va marcada, para que el modo fichas no la tome
        // por una ficha (LDT-61).
        $this->assertStringContainsString('<tr data-vacia>', $html);
    }

    public function test_sin_hueco_no_hay_fila(): void
    {
        $this->assertStringNotContainsString('data-append', $this->render([(object) ['name' => 'Ana']], conHueco: false));
    }
}
