<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Tests\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * El barril importa todas las hojas del paquete (LDT-53).
 *
 * Existe porque el fallo que evita es mudo. El consumidor importa
 * `zygma-tables.css` y confía en que ahí está todo; si alguien añade una hoja y
 * no la mete aquí, esa hoja no llega a ninguna aplicación y **nada falla**: la
 * regla no se aplica, la función no existe y la pantalla se ve «bien».
 *
 * Ya pasó dos veces con las hojas sueltas, en la misma semana: una aplicación
 * que lo consume se dejó `_acciones.css` y el menú volvió a los cuadrados
 * mudos; el sandbox se dejó `_movil.css` y perdió el responsive entero. El barril quita esa carga al
 * consumidor, y este test la quita a quien mantiene el paquete — que si no es
 * el siguiente que se olvida.
 */
class BarrilDeCssTest extends TestCase
{
    private const BARRIL = 'zygma-tables.css';

    public function test_el_barril_importa_todas_las_hojas_del_paquete(): void
    {
        $directorio = dirname(__DIR__, 2).'/resources/css';
        $barril = file_get_contents($directorio.'/'.self::BARRIL);

        $sinImportar = [];

        foreach (Finder::create()->files()->in($directorio)->name('*.css')->depth(0) as $hoja) {
            $nombre = $hoja->getFilename();

            if ($nombre === self::BARRIL) {
                continue;
            }

            if (! str_contains($barril, "./{$nombre}")) {
                $sinImportar[] = $nombre;
            }
        }

        $this->assertSame([], $sinImportar, sprintf(
            "Estas hojas no llegan a ninguna aplicación, y no va a fallar nada:\n  %s\n\n".
            'Añádelas a `resources/css/%s`.',
            implode("\n  ", $sinImportar),
            self::BARRIL,
        ));
    }

    /**
     * Y el barril no importa nada que no exista.
     *
     * El otro lado del mismo descuido: borrar una hoja y dejar su import. En
     * CSS eso no revienta —el navegador se come el 404 y sigue—, así que el
     * único aviso posible es éste.
     */
    public function test_el_barril_no_importa_hojas_que_ya_no_estan(): void
    {
        $directorio = dirname(__DIR__, 2).'/resources/css';
        $barril = file_get_contents($directorio.'/'.self::BARRIL);

        preg_match_all('#@import\s+"\./([^"]+)"#', $barril, $casa);

        $fantasmas = array_values(array_filter(
            $casa[1],
            fn (string $hoja): bool => ! file_exists($directorio.'/'.$hoja),
        ));

        $this->assertSame([], $fantasmas, 'El barril importa hojas que ya no existen: '.implode(', ', $fantasmas));
    }

    /**
     * Si el descubrimiento devolviera cero, los dos tests de arriba pasarían
     * sin comprobar nada. Es el «verde por omisión» que hace que una
     * comprobación mienta sin que nadie lo note.
     */
    public function test_hay_hojas_que_comprobar(): void
    {
        $hojas = Finder::create()->files()->in(dirname(__DIR__, 2).'/resources/css')->name('*.css')->depth(0);

        $this->assertGreaterThan(1, iterator_count($hojas), 'No se encontró ninguna hoja además del barril.');
    }
}
