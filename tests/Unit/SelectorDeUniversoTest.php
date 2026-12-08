<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Los universos del selector los da la app (LDT-127).
 *
 * la app de origen archiva contactos y los enseña en un universo propio, con sus
 * rótulos. Las demás tablas no pasan nada y tienen que seguir viendo los tres
 * de siempre. Las dos pieles pintan el selector por separado, así que se
 * prueban las dos.
 */
class SelectorDeUniversoTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function pieles(): array
    {
        return [
            'card' => ['x-ui.table.status'],
            'full' => ['x-ui.table-full.status'],
        ];
    }

    /** @param  array<int|string, string>|null  $opciones */
    private function render(string $piel, ?array $opciones = null, string $actual = 'activos'): string
    {
        $prop = $opciones === null ? '' : ':options="$opciones"';

        return Blade::render("<{$piel} :show=\"true\" :current=\"\$actual\" {$prop} />", [
            'opciones' => $opciones,
            'actual' => $actual,
        ]);
    }

    /** @return list<string> Los universos de los botones, en orden. */
    private function universos(string $html): array
    {
        preg_match_all("/\\\$set\('status', '([^']+)'\)/", $html, $coincidencias);

        return $coincidencias[1];
    }

    #[DataProvider('pieles')]
    public function test_sin_opciones_ofrece_los_tres_de_siempre(string $piel): void
    {
        $html = $this->render($piel);

        $this->assertSame(['activos', 'eliminados', 'todos'], $this->universos($html));
        $this->assertStringContainsString('table.status.eliminados', $html);
    }

    /** Con rótulo se lee el rótulo; sin él, la traducción de siempre. */
    #[DataProvider('pieles')]
    public function test_ofrece_los_universos_de_la_app(string $piel): void
    {
        $html = $this->render($piel, ['activos' => 'Mis contactos', 'archivados' => 'Archivados', 'todos'], actual: 'archivados');

        $this->assertSame(['activos', 'archivados', 'todos'], $this->universos($html));
        $this->assertStringContainsString('Mis contactos', $html);
        $this->assertStringContainsString('table.status.todos', $html);
        $this->assertStringNotContainsString('table.status.activos', $html);
        // El elegido es el que la app dice, aunque el universo sea suyo.
        $this->assertMatchesRegularExpression("/'archivados'\)\"\s+class=\"[^\"]*font-medium[^\"]*\"\s*>\s*Archivados/", $html);
    }
}
