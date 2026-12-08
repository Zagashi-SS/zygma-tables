<?php

declare(strict_types=1);

namespace Zygma\Tables\Docs;

use Illuminate\Support\Facades\Blade;
use RuntimeException;

/**
 * El inventario de las piezas del motor, leído del código (LDT-50).
 *
 * **Nada de esto se escribe a mano.** Cada pieza ya lleva encima lo que la
 * describe —un comentario Blade que dice qué es, y un `@props` que dice qué
 * recibe— así que un inventario escrito aparte sería una segunda copia de algo
 * que ya está dicho, y de las dos la que envejece es siempre la copia.
 *
 * Por qué importa aquí más que en otros sitios: las 12 páginas de la guía
 * envejecen cuando cambia un **comportamiento**, que es raro. Una ficha por
 * componente envejecería cuando cambia una **prop**, que es lo que más se
 * mueve. Escribir eso a mano no es documentar de más, es firmar una deuda con
 * intereses.
 *
 * Y el precedente está pagado: LDT-31 descubrió que los cuatro tests del
 * generador **comparaban texto** en vez de ejecutarlo, y por eso los stubs se
 * quedaron cuatro tickets atrás con la suite entera en verde. Lo único que en
 * este proyecto no ha mentido nunca es lo que un test ejecuta — de ahí que esta
 * clase sea pública y la use tanto el comando que escribe las páginas como el
 * test que las vigila. Si las dos cosas no salieran de aquí, volverían a
 * separarse.
 *
 * Lo que NO hace, a propósito: prosa. El porqué de cada pieza vive en la página
 * de la tarea que la usa, y si una pieza necesita tres párrafos, lo que falta es
 * un apartado en `vistas.md` y no una ficha.
 */
final class InventarioDePiezas
{
    /**
     * Las familias, y qué pieles montan cada una.
     *
     * Es el mismo reparto que documenta `docs/tablas/pieles.md`: no se deduce
     * de quién importa a quién porque un componente anónimo no importa a nadie
     * —se invoca por su nombre—, así que el directorio ES la pertenencia.
     *
     * @var array<string, array{titulo: string, archivo: string, pieles: string, resumen: string}>
     */
    public const FAMILIAS = [
        'zygma-table' => [
            'titulo' => 'El motor',
            'archivo' => 'piezas-motor',
            'pieles' => 'Todas',
            'resumen' => 'La tabla y sus dos piezas internas. No se publica: es el motor, no el cromo.',
        ],
        'ui/table' => [
            'titulo' => 'Cromo estándar',
            'archivo' => 'piezas-estandar',
            'pieles' => 'Estándar',
            'resumen' => 'La barra, los filtros, las acciones y el pie de la tabla dentro de la página.',
        ],
        'ui/table-full' => [
            'titulo' => 'Cromo a sangre',
            'archivo' => 'piezas-rejilla',
            'pieles' => 'Rejilla, Taller',
            'resumen' => 'Lo que cambia cuando la tabla ocupa el viewport y el marco lo pone la página.',
        ],
        'ui/table-card' => [
            'titulo' => 'Cromo en card',
            'archivo' => 'piezas-cerrada',
            'pieles' => 'Cerrada, Bandejas, Consola',
            'resumen' => 'Barra, filtros, datos y pie compartiendo una sola caja, con o sin pestañas.',
        ],
    ];

    /**
     * Las piezas que no son superficie pública.
     *
     * No se esconden: salen marcadas. Una pieza interna que desaparece del
     * inventario deja de estar vigilada, y la que más falta hace vigilar es
     * justo la que nadie mira.
     *
     * @var list<string>
     */
    public const INTERNAS = [
        'zygma-table.celda',
        'zygma-table.fila',
        'zygma-table.grupo',
        'ui.table._acciones-lista',
        'ui.table.select-all',
        'ui.table.bulk',
    ];

    /**
     * Dónde vive el motor, preguntado a Blade y no escrito aquí.
     *
     * El paquete se registra con `Blade::anonymousComponentPath()`, así que la
     * ruta la sabe el propio framework. Escribirla a mano —`../zygma-tables` o
     * `vendor/zygma/tables`— daría dos respuestas distintas según de
     * dónde venga el paquete, y una de las dos estaría siempre mal.
     */
    public function raiz(): string
    {
        foreach (Blade::getAnonymousComponentPaths() as $registrada) {
            if (is_file($registrada['path'].'/zygma-table.blade.php')) {
                return realpath($registrada['path']) ?: $registrada['path'];
            }
        }

        throw new RuntimeException(
            'No se encontró la raíz de los componentes del motor. Se busca entre las rutas '
            .'que registra `Blade::anonymousComponentPath()` la que contenga `zygma-table.blade.php`.'
        );
    }

    /**
     * Todas las piezas, agrupadas por familia y en el orden de sus archivos.
     *
     * @return array<string, list<array{
     *     tag: string, nombre: string, ruta: string, interna: bool,
     *     resumen: string, props: list<array{nombre: string, default: ?string}>, slot: bool
     * }>>
     */
    public function porFamilia(): array
    {
        $raiz = $this->raiz();
        $familias = array_fill_keys(array_keys(self::FAMILIAS), []);

        foreach ($this->archivos($raiz) as $archivo) {
            $relativa = substr($archivo, strlen($raiz) + 1, -strlen('.blade.php'));
            $familia = str_contains($relativa, '/') ? dirname($relativa) : 'zygma-table';

            // Una pieza en una carpeta que este inventario no conoce es un aviso,
            // no algo que saltarse: significa que el motor creció por un sitio
            // que la guía todavía no nombra.
            if (! isset($familias[$familia])) {
                throw new RuntimeException(
                    "La pieza «{$relativa}» vive en una familia que el inventario no conoce: «{$familia}». "
                    .'Añádela a `InventarioDePiezas::FAMILIAS` con su archivo y sus pieles.'
                );
            }

            $familias[$familia][] = $this->leer($archivo, $relativa);
        }

        return $familias;
    }

    /**
     * @return list<string>
     */
    private function archivos(string $raiz): array
    {
        $archivos = [];

        $arbol = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($arbol as $archivo) {
            if (str_ends_with((string) $archivo, '.blade.php')) {
                $archivos[] = (string) $archivo;
            }
        }

        sort($archivos);

        return $archivos;
    }

    /**
     * @return array{
     *     tag: string, nombre: string, ruta: string, interna: bool,
     *     resumen: string, props: list<array{nombre: string, default: ?string}>, slot: bool
     * }
     */
    private function leer(string $archivo, string $relativa): array
    {
        $fuente = (string) file_get_contents($archivo);
        $nombre = str_replace('/', '.', $relativa);

        return [
            'tag' => '<x-'.$nombre.'>',
            'nombre' => $nombre,
            'ruta' => $relativa.'.blade.php',
            'interna' => in_array($nombre, self::INTERNAS, true),
            'resumen' => $this->resumen($fuente),
            'props' => $this->props($fuente),
            // El slot por defecto. Los con nombre NO se deducen: un
            // `{{ $trigger }}` y una variable local de un `@php` se escriben
            // igual, y un inventario que a veces inventa un slot es peor que uno
            // que no los liste.
            'slot' => str_contains($fuente, '$slot'),
        ];
    }

    /**
     * La primera frase del primer comentario Blade del archivo.
     *
     * **El primero que haya, no uno anclado al arranque.** Anclado, seis piezas
     * salían «sin comentario de cabecera» teniéndolo: en este paquete la mitad
     * de los archivos abren con `@props(...)` y ponen la descripción justo
     * debajo. `ui/table/actions.blade.php` es el caso claro — «Las acciones de
     * una fila: un botón en reposo, todas al abrir» estaba escrito desde
     * siempre, setenta y cinco líneas más abajo, y el inventario pedía que
     * alguien lo escribiera.
     *
     * El corte de la frase busca un punto seguido de espacio o fin de línea,
     * así que «3.631 productos» no parte la frase por la mitad.
     */
    private function resumen(string $fuente): string
    {
        if (! preg_match('/\{\{--(.*?)--\}\}/s', $fuente, $bloque)) {
            return '';
        }

        $texto = trim(preg_replace('/\s+/', ' ', $bloque[1]) ?? '');

        if (preg_match('/^(.+?\.)(?:\s|$)/u', $texto, $frase)) {
            return trim($frase[1]);
        }

        return $texto;
    }

    /**
     * Los `@props`, con su default tal y como está escrito.
     *
     * Se lee el bloque literal en vez de evaluarlo: lo que documenta una prop
     * es lo que pone el código —`null`, `'registro'`, `false`—, no el valor al
     * que eso se resuelve.
     *
     * @return list<array{nombre: string, default: ?string}>
     */
    private function props(string $fuente): array
    {
        if (! preg_match('/@props\(\[(.*?)\n\]\)/s', $fuente, $bloque)) {
            return [];
        }

        // Los comentarios de dentro del bloque explican el porqué de una prop y
        // pueden llevar comas, comillas y hasta un `=>` de ejemplo.
        $cuerpo = preg_replace('#//[^\n]*#', '', $bloque[1]) ?? '';
        $props = [];

        // Una prop por línea, con el default hasta la coma del final: un default
        // que es una lista lleva comas dentro (LDT-127). Una lista partida en
        // varias líneas se perdería; no hay ninguna.
        preg_match_all(
            "/^\s*'([A-Za-z][A-Za-z0-9_]*)'\s*(?:=>\s*(.+?))?\s*,\s*$/m",
            $cuerpo,
            $encontradas,
            PREG_SET_ORDER,
        );

        foreach ($encontradas as $prop) {
            $props[] = [
                'nombre' => $prop[1],
                'default' => isset($prop[2]) && trim($prop[2]) !== '' ? trim($prop[2]) : null,
            ];
        }

        return $props;
    }
}
