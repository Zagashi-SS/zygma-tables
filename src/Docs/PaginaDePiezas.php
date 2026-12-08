<?php

declare(strict_types=1);

namespace Zygma\Tables\Docs;

/**
 * El markdown de una familia de piezas, compuesto desde el inventario (LDT-50).
 *
 * Vive separado del comando a propósito: lo que escribe los archivos y lo que
 * comprueba que están al día tienen que producir **exactamente el mismo texto**,
 * y la única forma de garantizarlo es que sea el mismo código. Si el comando
 * compusiera por su cuenta, el test sólo probaría que el test sabe componer.
 */
final class PaginaDePiezas
{
    public function __construct(private readonly InventarioDePiezas $inventario) {}

    /**
     * Todas las páginas: slug del archivo => contenido.
     *
     * @return array<string, string>
     */
    public function todas(): array
    {
        $paginas = [];

        foreach ($this->inventario->porFamilia() as $familia => $piezas) {
            $meta = InventarioDePiezas::FAMILIAS[$familia];
            $paginas[$meta['archivo']] = $this->componer($familia, $meta, $piezas);
        }

        return $paginas;
    }

    /**
     * @param  array{titulo: string, archivo: string, pieles: string, resumen: string}  $meta
     * @param  list<array{tag: string, nombre: string, ruta: string, interna: bool, resumen: string, props: list<array{nombre: string, default: ?string}>, slot: bool}>  $piezas
     */
    private function componer(string $familia, array $meta, array $piezas): string
    {
        $publicas = array_values(array_filter($piezas, fn (array $p): bool => ! $p['interna']));
        $internas = array_values(array_filter($piezas, fn (array $p): bool => $p['interna']));

        $lineas = [
            '# '.$meta['titulo'],
            '',
            '<!-- Generado por `php artisan zygma-table:docs` (LDT-50). No editar a mano:',
            '     `PiezasAlDiaTest` compara este archivo contra el código y se cae si difieren. -->',
            '',
            $meta['resumen'],
            '',
            '| | |',
            '| --- | --- |',
            '| **Directorio** | `'.$familia.'/` |',
            '| **Pieles que lo montan** | '.$meta['pieles'].' |',
            '| **Piezas** | '.count($publicas).' públicas'
                .($internas === [] ? '' : ', '.count($internas).' internas').' |',
            '',
            'De cada pieza sale sólo lo que el código ya sabe: la primera frase de su',
            'comentario y sus `@props` con el default tal y como está escrito. **El porqué no',
            'está aquí**, está en la página de la tarea que la usa — si una pieza necesita tres',
            'párrafos, lo que falta es un apartado allí y no una ficha.',
            '',
        ];

        foreach ($publicas as $pieza) {
            $lineas = array_merge($lineas, $this->ficha($pieza));
        }

        if ($internas !== []) {
            $lineas[] = '---';
            $lineas[] = '';
            $lineas[] = '## Piezas internas';
            $lineas[] = '';
            $lineas[] = 'Sueltas no significan nada: existen porque la tabla las incluye. Salen aquí';
            $lineas[] = 'marcadas y no escondidas — una pieza fuera del inventario deja de estar';
            $lineas[] = 'vigilada, y la que más falta hace vigilar es la que nadie mira.';
            $lineas[] = '';

            foreach ($internas as $pieza) {
                $lineas = array_merge($lineas, $this->ficha($pieza));
            }
        }

        $lineas[] = '---';
        $lineas[] = '';
        $lineas[] = '[← Volver al índice de la guía](README.md)';

        return implode("\n", $lineas)."\n";
    }

    /**
     * @param  array{tag: string, nombre: string, ruta: string, interna: bool, resumen: string, props: list<array{nombre: string, default: ?string}>, slot: bool}  $pieza
     * @return list<string>
     */
    private function ficha(array $pieza): array
    {
        $lineas = [
            '### `'.$pieza['tag'].'`',
            '',
            $pieza['resumen'] !== ''
                ? $pieza['resumen']
                : '_Sin comentario de cabecera._ Es lo primero que lee quien la abre, así que vale la pena escribirlo.',
            '',
        ];

        if ($pieza['props'] !== []) {
            $lineas[] = '| Prop | Por defecto |';
            $lineas[] = '| --- | --- |';

            foreach ($pieza['props'] as $prop) {
                $lineas[] = '| `'.$prop['nombre'].'` | '
                    .($prop['default'] === null ? '**obligatoria**' : '`'.$prop['default'].'`').' |';
            }

            $lineas[] = '';
        }

        $notas = [];

        if ($pieza['props'] === []) {
            $notas[] = 'no declara `@props`';
        }

        if ($pieza['slot']) {
            $notas[] = 'recibe contenido por su slot';
        }

        $notas[] = '`'.$pieza['ruta'].'`';

        $lineas[] = implode(' · ', $notas);
        $lineas[] = '';

        return $lineas;
    }
}
