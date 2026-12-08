<?php

declare(strict_types=1);

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Docs\InventarioDePiezas;
use Zygma\Tables\Docs\PaginaDePiezas;
use Zygma\Tables\Tests\TestCase;

/**
 * El motor se describe a sí mismo (LDT-50).
 *
 * Esto nació en el sandbox, y ahí estaba mal puesto: lo que el inventario lee
 * son los componentes **de este paquete**, así que un motor que no puede
 * describirse solo depende de que su consumidor lo haga — y el día que salga a
 * Composer, esa descripción no viaja con él. Es el noveno defecto que dejó
 * abierto LDT-34, «la guía apunta al sandbox».
 *
 * Lo que se prueba aquí es lo que el consumidor no puede probar: que el barrido
 * encuentra el árbol **desde dentro del paquete**, sin una aplicación alrededor
 * que le diga dónde mirar.
 */
class InventarioDePiezasTest extends TestCase
{
    /**
     * La raíz se resuelve preguntándole a Blade, no escribiéndola.
     *
     * Aquí corre sobre Testbench, donde `base_path()` es una aplicación de
     * juguete y no el paquete. Si `raiz()` dependiera de una ruta escrita a
     * mano —`../zygma-tables`, `vendor/zygma/tables`— este test no
     * pasaría, y ésa es justamente la razón de resolverla por el registro de
     * componentes anónimos.
     */
    public function test_encuentra_su_propio_arbol_sin_aplicacion_alrededor(): void
    {
        $raiz = (new InventarioDePiezas)->raiz();

        $this->assertFileExists($raiz.'/zygma-table.blade.php');
        $this->assertStringNotContainsString('/vendor/orchestra/', $raiz);
    }

    public function test_agrupa_las_piezas_por_familia(): void
    {
        $familias = (new InventarioDePiezas)->porFamilia();

        $this->assertSame(
            array_keys(InventarioDePiezas::FAMILIAS),
            array_keys($familias),
            'El inventario devolvió familias que no declara, o se dejó alguna.',
        );

        foreach ($familias as $familia => $piezas) {
            $this->assertNotEmpty($piezas, "La familia «{$familia}» salió vacía.");
        }
    }

    /**
     * De cada pieza sale lo que el código ya sabe: su resumen y sus props.
     *
     * Se comprueba sobre `ui.table.actions`, que es la que más tiene: props
     * obligatorias, props con default y un `@props` largo con comentarios
     * dentro —que es donde el parseo se rompería si mirara el bloque en crudo—.
     */
    public function test_lee_el_resumen_y_las_props_de_una_pieza(): void
    {
        $acciones = null;

        foreach ((new InventarioDePiezas)->porFamilia()['ui/table'] as $pieza) {
            if ($pieza['nombre'] === 'ui.table.actions') {
                $acciones = $pieza;
            }
        }

        $this->assertNotNull($acciones, 'No se encontró `ui.table.actions`.');
        $this->assertNotSame('', $acciones['resumen'], 'La pieza tiene comentario de cabecera y salió sin resumen.');

        $props = array_column($acciones['props'], 'default', 'nombre');

        $this->assertArrayHasKey('row', $props);
        $this->assertNull($props['row'], '`row` no tiene default y se leyó como si lo tuviera.');
        $this->assertSame("'registro'", $props['model'], 'El default se lee tal y como lo escribe el código, con sus comillas.');
    }

    /**
     * Los comentarios de dentro del `@props` no se leen como props.
     *
     * Es el modo de fallo del parseo: esos bloques llevan comentarios con comas,
     * comillas y hasta un `=>` de ejemplo, y un barrido ingenuo saca props que
     * no existen. Como no revienta nada, la página saldría con props inventadas.
     */
    public function test_los_comentarios_del_bloque_no_se_cuelan_como_props(): void
    {
        foreach ((new InventarioDePiezas)->porFamilia() as $piezas) {
            foreach ($piezas as $pieza) {
                foreach ($pieza['props'] as $prop) {
                    $this->assertMatchesRegularExpression(
                        '/^[A-Za-z][A-Za-z0-9_]*$/',
                        $prop['nombre'],
                        "«{$pieza['nombre']}» declara una prop con un nombre imposible: «{$prop['nombre']}».",
                    );
                }
            }
        }
    }

    /**
     * Un default que es una lista se lee entero (LDT-127).
     *
     * Cortando en la primera coma, el `options` del selector de universo salía
     * como `['activos'`, y `'eliminados'` se leía como otra prop, obligatoria.
     */
    public function test_un_default_de_lista_se_lee_entero(): void
    {
        $piezas = array_column((new InventarioDePiezas)->porFamilia()['ui/table'], 'props', 'nombre');
        $props = array_column($piezas['ui.table.status'], 'default', 'nombre');

        $this->assertSame("['activos', 'eliminados', 'todos']", $props['options']);
        $this->assertArrayNotHasKey('eliminados', $props);
    }

    /** Y las páginas se componen enteras, una por familia. */
    public function test_compone_una_pagina_por_familia(): void
    {
        $paginas = (new PaginaDePiezas(new InventarioDePiezas))->todas();

        $this->assertSame(
            array_column(InventarioDePiezas::FAMILIAS, 'archivo'),
            array_keys($paginas),
        );

        foreach ($paginas as $slug => $contenido) {
            $this->assertStringContainsString('Generado por `php artisan zygma-table:docs`', $contenido,
                "«{$slug}» no lleva la marca de generado, y de esa marca depende su exención del límite de líneas.");
            $this->assertStringContainsString('### `<x-', $contenido, "«{$slug}» no lista ninguna pieza.");
        }
    }
}
