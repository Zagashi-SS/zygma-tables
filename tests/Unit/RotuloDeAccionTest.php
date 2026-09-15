<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

/**
 * El rótulo visible y el nombre accesible pueden decir cosas distintas (LDT-46).
 *
 * El modo `menu` pinta el rótulo desde el atributo, no desde texto en el Blade,
 * porque el modo se decide al pintar la fila y la acción no puede saberlo. Lo
 * que este test fija es de QUÉ atributo: `data-rotulo`, y no el `aria-label`.
 *
 * La diferencia no es teórica. Un control deshabilitado tiene que explicarle a
 * un lector de pantalla por qué no se puede pulsar —«No se puede invitar · esta
 * cuenta no tiene correo»— mientras en pantalla sólo nombra la cosa —«Sin
 * correo guardado»—. Con el rótulo saliendo del aria, esa entrada del menú
 * pasaba de 120 a 285px y se cortaba justo en la explicación.
 */
class RotuloDeAccionTest extends TestCase
{
    private function accion(string $atributos): string
    {
        return Blade::render('<x-ui.table.action icon="lucide-pencil" '.$atributos.' />');
    }

    /** Sin declarar nada, los dos textos son el mismo y no hay que saber de esto. */
    public function test_por_defecto_el_rotulo_y_el_nombre_accesible_coinciden(): void
    {
        $html = $this->accion('label="Editar producto"');

        $this->assertStringContainsString('data-rotulo="Editar producto"', $html);
        $this->assertStringContainsString('aria-label="Editar producto"', $html);
    }

    /**
     * Y al declarar `aria`, cada uno se va por su lado.
     *
     * El que se queda en `data-rotulo` es el `label`: lo que se lee en el menú
     * es el rótulo corto, y lo que se oye es la explicación entera.
     */
    public function test_el_nombre_accesible_puede_decir_mas_que_el_rotulo(): void
    {
        $html = $this->accion(
            'label="Sin correo guardado" aria="No se puede invitar · esta cuenta no tiene correo"'
        );

        $this->assertStringContainsString('data-rotulo="Sin correo guardado"', $html);
        $this->assertStringContainsString('aria-label="No se puede invitar', $html);
    }

    /** El tooltip sigue al rótulo y no al aria: en línea se ve el nombre corto. */
    public function test_el_tooltip_nombra_la_accion_no_la_explica(): void
    {
        $html = $this->accion('label="Sin correo guardado" aria="No se puede invitar · sin correo"');

        $this->assertStringContainsString('x-tooltip="Sin correo guardado"', $html);
    }

    /** Y un enlace se comporta igual que un botón: editar navega, pero rotula igual. */
    public function test_un_enlace_rotula_como_un_boton(): void
    {
        $html = $this->accion('label="Ver la ficha" aria="Ver la ficha de Vianey Velazquez" href="/fichas"');

        $this->assertStringContainsString('href="/fichas"', $html);
        $this->assertStringContainsString('wire:navigate', $html);
        $this->assertStringContainsString('data-rotulo="Ver la ficha"', $html);
        $this->assertStringContainsString('aria-label="Ver la ficha de Vianey Velazquez"', $html);
    }
}
