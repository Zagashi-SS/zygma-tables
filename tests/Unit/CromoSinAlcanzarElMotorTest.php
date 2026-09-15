<?php

namespace Zygma\Tables\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Ninguna pieza del cromo alcanza el DOM del motor para escribirle (LDT-52).
 *
 * El cromo —`resources/views/components/ui/**`— se publica al consumidor con
 * `vendor:publish --tag=zygma-tables-chrome`: lo copia y lo edita. El motor
 * —`components/zygma-table*`— no. Son dos lados de una frontera, y hasta LDT-52
 * había una pieza que la cruzaba sin decirlo: `ui/table/actions.blade.php`
 * subía con `closest('table')` hasta el `<table>` y le escribía
 * `--zygma-table-acciones`, que además **lee el servidor** dentro del `calc()`
 * que desplaza las columnas fijadas.
 *
 * Lo que hace falta proteger no es el estilo, es el MODO DE FALLO. `closest()`
 * no revienta cuando deja de encontrar lo que busca: devuelve `null`, el `?.`
 * se lo traga y la medida no se aplica. Basta con que alguien envuelva la tabla
 * en otro nodo para que las columnas fijadas se desplacen mal **sin que nada
 * avise**, ni en la consola ni en la suite.
 *
 * Ahora el ancho viaja por un evento que burbuja y el motor lo escribe en su
 * propia caja. Este test vigila que nadie vuelva al atajo.
 */
class CromoSinAlcanzarElMotorTest extends TestCase
{
    /**
     * Los nodos que son del motor. Un `closest('th, td')` no está aquí a
     * propósito: preguntarle su relleno al contenedor DENTRO del que vives es
     * normal, y no le escribe nada. Lo que se persigue es SUBIR hasta la tabla.
     */
    private const DEL_MOTOR = ['table', 'tbody', 'thead', '.zygma-table-scroll', '.zygma-table-caja'];

    /**
     * @return array<string, string>
     */
    private function piezasDelCromo(): array
    {
        $piezas = [];

        $arbol = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                __DIR__.'/../../resources/views/components/ui',
                \FilesystemIterator::SKIP_DOTS,
            ),
        );

        foreach ($arbol as $archivo) {
            if (str_ends_with((string) $archivo, '.blade.php')) {
                $piezas[basename((string) $archivo)] = (string) file_get_contents((string) $archivo);
            }
        }

        return $piezas;
    }

    /**
     * El guardia del guardia: si la carpeta se mueve o se renombra, el barrido
     * se quedaría vacío y este test pasaría sin mirar nada.
     */
    public function test_el_barrido_encuentra_las_piezas_del_cromo(): void
    {
        $this->assertGreaterThan(10, count($this->piezasDelCromo()));
    }

    public function test_ninguna_pieza_del_cromo_sube_al_dom_del_motor(): void
    {
        $culpables = [];

        foreach ($this->piezasDelCromo() as $nombre => $fuente) {
            foreach (self::DEL_MOTOR as $nodo) {
                if (preg_match('/closest\(\s*[\'"]'.preg_quote($nodo, '/').'[\'"]/', $fuente)) {
                    $culpables[] = $nombre.' → closest(\''.$nodo.'\')';
                }
            }
        }

        $this->assertSame([], $culpables, sprintf(
            "Estas piezas del cromo alcanzan el DOM del motor por el DOM:\n  %s\n\n".
            "El cromo es publicable y el motor no: una pieza que el consumidor puede copiar\n".
            "no debe mutar lo que el motor considera suyo por una vía que ningún contrato\n".
            "declara. Y `closest()` no falla al no encontrar — deja de aplicar en silencio.\n\n".
            'Manda el dato con un evento que burbuje y deja que el motor lo escriba.',
            implode("\n  ", $culpables),
        ));
    }
}
