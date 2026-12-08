<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;

/**
 * La celda activa y el teclado, en el marcado (LDT-71).
 *
 * Que las flechas lleguen a donde deben se prueba en el humo del sandbox, en
 * un navegador de verdad. Aquí se fija lo que lo hace posible y lo que no
 * debe cambiar: qué tabla es una rejilla, qué celdas se recorren y cuáles no.
 */
class NavegacionConTecladoTest extends TestCase
{
    /** @param  array<int, Column>  $columns */
    private function render(array $columns, string $props = ''): string
    {
        $fila = new User(['name' => 'Ana', 'email' => 'ana@x.test']);
        $fila->id = 7;

        return Blade::render(
            "<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\" {$props}>\n@cell('action', \$row)\n<button>Borrar</button>\n@endcell\n</x-zygma-table>",
            [
                'headers' => array_map(fn (Column $column): array => $column->toHeader(), $columns),
                // Paginada: la casilla de la cabecera marca la página.
                'rows' => new LengthAwarePaginator([$fila], total: 1, perPage: 25),
            ],
        );
    }

    /** Una tabla de sólo lectura pinta lo de siempre: ni rejilla ni celdas que recorrer. */
    public function test_una_tabla_que_no_edita_no_es_una_rejilla(): void
    {
        $html = $this->render([Column::make('Nombre', 'name'), Column::action()]);

        $this->assertStringNotContainsString('role="grid"', $html);
        $this->assertStringNotContainsString('data-celda', $html);
    }

    /** Lo que cuenta es lo que puede quien mira: sin el permiso, tampoco. */
    public function test_sin_el_permiso_de_editar_no_es_una_rejilla(): void
    {
        Gate::define('editar nombres', fn (?object $usuario = null): bool => false);

        $html = $this->render([Column::make('Nombre', 'name')->editable(can: 'editar nombres'), Column::action()]);

        $this->assertStringNotContainsString('role="grid"', $html);
    }

    /**
     * Con una columna editable, toda celda de datos se recorre —la que no se
     * edita, como sólo lectura— y la de acciones no, que ya tiene sus botones.
     */
    public function test_una_tabla_que_edita_recorre_sus_celdas_de_datos(): void
    {
        $html = $this->render([
            Column::make('Nombre', 'name')->editable(),
            Column::make('Correo', 'email'),
            Column::action(),
        ]);

        $this->assertStringContainsString('role="grid"', $html);
        $this->assertMatchesRegularExpression('/data-editable\s+data-celda\s+data-fila="7"\s+data-columna="name"/', $html);
        $this->assertMatchesRegularExpression('/data-fila="7" data-columna="email"[^>]*data-celda aria-readonly="true"/', $html);
        // Como atributo, no dentro de los selectores del JS de la tabla.
        $this->assertSame(2, preg_match_all('/\sdata-celda\s/', $html));
    }

    /**
     * En una tabla que edita, la casilla de selección es una celda de la
     * rejilla (LDT-86): se recorre con las flechas y la casilla no es parada de
     * Tab por su cuenta. En una que no edita, la casilla es la de siempre.
     */
    public function test_la_casilla_de_seleccion_es_una_celda_de_la_rejilla(): void
    {
        $edita = $this->render([Column::make('Nombre', 'name')->editable(), Column::action()], 'selectable :selected="[]"');
        $this->assertMatchesRegularExpression('/data-seleccion\s+data-celda data-fila="7" data-columna="_seleccion"/', $edita);
        $this->assertMatchesRegularExpression('/value="7"[^>]*tabindex="-1"/', $edita);

        $lista = $this->render([Column::make('Nombre', 'name'), Column::action()], 'selectable :selected="[]"');
        $this->assertStringNotContainsString('data-columna="_seleccion"', $lista);
        $this->assertDoesNotMatchRegularExpression('/value="7"[^>]*tabindex="-1"/', $lista);
    }

    /**
     * La activa se ve como en una hoja de cálculo (LDT-92): un recuadro que
     * cuelga de `data-activa` y no del foco —lleno en la que se edita,
     * punteado en la que sólo se recorre—, y sin el contorno de foco de antes.
     */
    public function test_la_activa_se_marca_por_atributo_y_no_por_el_foco(): void
    {
        $html = $this->render([
            Column::make('Nombre', 'name')->editable(),
            Column::make('Correo', 'email'),
            Column::action(),
        ]);

        $this->assertSame(2, substr_count($html, 'x-bind:data-activa="esActiva($el)"'));
        $this->assertStringContainsString('data-activa:after:border-[var(--ui-primary-500,var(--color-primary-500))]', $html);
        $this->assertStringContainsString('data-activa:after:border-dashed', $html);
        $this->assertStringNotContainsString('-mx-2 -my-1 min-h-7 rounded', $html);
    }

    /**
     * En modo hoja (LDT-94), el recuadro de la activa va encima del editor y
     * es el único borde; el editor va sin el suyo, con el texto a 16px. Sin la
     * prop, la tabla queda como en LDT-92.
     */
    public function test_el_modo_hoja_deja_un_solo_borde(): void
    {
        $columnas = [Column::make('Nombre', 'name')->editable(), Column::action()];

        $hoja = $this->render($columnas, 'sheet');
        $this->assertStringContainsString('data-activa:after:z-[12]', $hoja);
        $this->assertStringContainsString('data-con-error:data-activa:after:border-danger', $hoja);
        $this->assertStringContainsString('border-0 px-4 text-base sm:text-sm text-content outline-none', $hoja);
        $this->assertStringNotContainsString('border-2 px-[14px]', $hoja);

        $normal = $this->render($columnas);
        $this->assertStringContainsString('border-2 px-[14px]', $normal);
        $this->assertStringNotContainsString('data-activa:after:z-[12]', $normal);
    }

    /**
     * En modo hoja, la activa que no se edita lleva el mismo recuadro sólido
     * que las editables (LDT-95): el punteado es el «copiado» de Excel. Sin la
     * prop, el punteado de siempre. Sigue siendo de sólo lectura.
     */
    public function test_en_modo_hoja_la_activa_de_solo_lectura_es_solida(): void
    {
        $columnas = [Column::make('Nombre', 'name')->editable(), Column::make('Correo', 'email'), Column::action()];

        $hoja = $this->render($columnas, 'sheet selectable :selected="[]"');
        $this->assertStringNotContainsString('data-activa:after:border-dashed', $hoja);
        $this->assertMatchesRegularExpression('/data-columna="email"[^>]*aria-readonly="true"/', $hoja);
        $this->assertSame(3, substr_count($hoja, 'data-activa:after:z-[12]'));

        $this->assertStringContainsString('data-activa:after:border-dashed', $this->render($columnas, 'selectable :selected="[]"'));
    }

    /**
     * El JS de la rejilla sale tal cual en el HTML, y Livewire busca las
     * etiquetas de script con una expresión que, ante una apertura sin
     * cierre, recorre la página entera y se rinde: el componente se pintaba
     * vacío (LDT-94). Ni en un comentario.
     */
    public function test_la_rejilla_no_pinta_etiquetas_de_script(): void
    {
        $html = $this->render([Column::make('Nombre', 'name')->editable(), Column::action()], 'sheet');

        $this->assertStringNotContainsStringIgnoringCase('<script', $html);
    }

    /**
     * Con `append-on-enter`, la tabla publica qué método pide una fila y si
     * está en la última página (LDT-80). Como atributos y no en su `x-data`,
     * que no se relee: la página cambia con cada render.
     */
    public function test_la_tabla_dice_que_metodo_pide_una_fila_y_si_es_la_ultima_pagina(): void
    {
        $columnas = [Column::make('Nombre', 'name')->editable(), Column::action()];

        $html = $this->render($columnas, 'append-on-enter="agregarFila"');
        $this->assertStringContainsString('data-agrega-fila="agregarFila"', $html);
        $this->assertStringContainsString('data-ultima-pagina="true"', $html);
        $this->assertStringNotContainsString('data-agrega-fila', $this->render($columnas));

        $fila = new User(['name' => 'Ana']);
        $fila->id = 7;
        $conMas = Blade::render(
            "<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\" append-on-enter=\"agregarFila\">\n@cell('action', \$row)\nx\n@endcell\n</x-zygma-table>",
            [
                'headers' => array_map(fn (Column $column): array => $column->toHeader(), $columnas),
                'rows' => new LengthAwarePaginator([$fila], total: 30, perPage: 1, currentPage: 1),
            ],
        );
        $this->assertStringContainsString('data-ultima-pagina="false"', $conMas);
    }

    /**
     * Un clic abre el editor sólo si la vista lo pide (LDT-75): en un listado,
     * un clic para seleccionar o copiar abriría editores sin querer.
     */
    public function test_editar_con_un_clic_es_cosa_de_la_vista(): void
    {
        $columnas = [Column::make('Nombre', 'name')->editable(), Column::action()];

        $this->assertStringContainsString('editaConUnClic: false', $this->render($columnas));
        $this->assertStringContainsString('editaConUnClic: true', $this->render($columnas, 'edit-on-click'));
        // Con Mayús no abre: extiende el rango (LDT-135).
        $this->assertStringContainsString('x-on:click="editaConUnClic && ! $event.shiftKey && abrir(null, true)"', $this->render($columnas));
    }
}
