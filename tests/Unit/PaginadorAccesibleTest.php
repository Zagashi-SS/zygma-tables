<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * «Anterior» y «Siguiente» son el nombre accesible de sus botones (LDT-146).
 *
 * El paginador las pinta en un `aria-label`, y `{{ }}` escapa el `&`: con
 * `&laquo;` dentro, un lector de pantalla leía la entidad letra por letra. La
 * flecha ya la dibuja el botón, así que el nombre es la palabra sola.
 */
class PaginadorAccesibleTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function idiomas(): array
    {
        return ['español' => ['es'], 'inglés' => ['en']];
    }

    #[DataProvider('idiomas')]
    public function test_anterior_y_siguiente_no_llevan_entidades(string $idioma): void
    {
        app()->setLocale($idioma);

        foreach (['previous', 'next'] as $clave) {
            $texto = __("zygma-tables::pagination.{$clave}");

            $this->assertNotSame("zygma-tables::pagination.{$clave}", $texto, "Falta la traducción de {$clave}.");
            $this->assertStringNotContainsString('&', $texto);
        }
    }
}
