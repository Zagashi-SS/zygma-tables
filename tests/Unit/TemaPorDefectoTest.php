<?php

namespace Zygma\Tables\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * El tema por defecto, `resources/css/opcionales/tema.css`, define todo lo que
 * el cromo pinta (LDT-144).
 *
 * Es la hoja que importa la app que no trae sistema de diseño propio. Si una
 * vista empieza a usar un token que el tema no define, en esa app la clase no
 * genera nada y el cromo pierde el color sin que nada falle. Sólo se nota en una
 * instalación limpia, que es donde nadie mira.
 */
class TemaPorDefectoTest extends TestCase
{
    private const TEMA = 'resources/css/opcionales/tema.css';

    /** Los tokens de color que piden las vistas: `bg-panel`, `border-b-line`, `text-primary-600`… */
    public function test_el_tema_define_los_colores_que_usan_las_vistas(): void
    {
        $tema = $this->tema();
        $usados = [];

        foreach (Finder::create()->files()->in($this->raiz().'/resources/views')->name('*.blade.php') as $vista) {
            preg_match_all(
                '/\b(?:bg|text|border(?:-[trblxyse])?|ring|divide|outline|fill|stroke|from|via|to|shadow|accent|caret|decoration)-'
                .'(canvas|panel(?:-alt)?|line(?:-strong)?|content(?:-muted|-subtle|-invert)?|danger|success|warning|info|primary-\d{2,3})\b/',
                $vista->getContents(),
                $coincidencias,
            );
            $usados = [...$usados, ...$coincidencias[1]];
        }

        $faltan = array_values(array_filter(
            array_unique($usados),
            fn (string $token): bool => ! str_contains($tema, "--color-{$token}:"),
        ));

        $this->assertNotSame([], $usados, 'No se encontró ningún token: la expresión dejó de ver las vistas.');
        $this->assertSame([], $faltan, 'Las vistas usan colores que el tema por defecto no define.');
    }

    /** Las variables `--ui-*` que las hojas y las vistas leen sin valor de respaldo. */
    public function test_el_tema_define_las_variables_que_se_leen_sin_respaldo(): void
    {
        $tema = $this->tema();
        $leidas = [];

        $archivos = Finder::create()->files()->in([$this->raiz().'/resources/css', $this->raiz().'/resources/views'])
            ->name(['*.css', '*.blade.php'])->notPath('opcionales');

        foreach ($archivos as $archivo) {
            // Sin coma después del nombre: la que trae respaldo se cuida sola.
            preg_match_all('/var\(--ui-([a-z0-9-]+)\)/', $archivo->getContents(), $coincidencias);
            $leidas = [...$leidas, ...$coincidencias[1]];
        }

        $faltan = array_values(array_filter(
            array_unique($leidas),
            fn (string $variable): bool => ! str_contains($tema, "--ui-{$variable}:"),
        ));

        $this->assertSame([], $faltan, 'El motor lee variables que el tema por defecto no define.');
    }

    private function tema(): string
    {
        return (string) file_get_contents($this->raiz().'/'.self::TEMA);
    }

    private function raiz(): string
    {
        return dirname(__DIR__, 2);
    }
}
