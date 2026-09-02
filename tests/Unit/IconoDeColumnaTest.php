<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\TestCase;

/**
 * El icono de una columna (LDT-35).
 *
 * Es una declaración y no presentación: va en `toHeader()` para que la vista
 * decida cómo pintarlo, en vez de incrustarse en el `label` —que además leen el
 * selector de columnas, la chapa de orden y tres `aria-label`—.
 */
class IconoDeColumnaTest extends TestCase
{
    public function test_a_declared_icon_reaches_the_header(): void
    {
        $header = Column::make('Nombre', 'name')->icon('lucide-user')->toHeader();

        $this->assertSame('lucide-user', $header['icon']);
    }

    /**
     * Y sin declararlo la clave llega como `null`, no ausente.
     *
     * La diferencia importa: la vista pregunta `$header['icon'] ?? null`, y una
     * clave que a veces está y a veces no obliga a que todas las pieles se
     * acuerden del `??`. Con `null` siempre presente, olvidarlo no rompe nada.
     */
    public function test_without_an_icon_the_key_is_null_not_missing(): void
    {
        $header = Column::make('Nombre', 'name')->toHeader();

        $this->assertArrayHasKey('icon', $header);
        $this->assertNull($header['icon']);
    }

    /** El nombre del icono no se valida: el paquete no sabe qué juego hay instalado. */
    public function test_the_icon_name_is_not_validated(): void
    {
        $header = Column::make('Nombre', 'name')->icon('heroicon-o-user')->toHeader();

        $this->assertSame('heroicon-o-user', $header['icon']);
    }
}
