<?php

declare(strict_types=1);

namespace Zygma\Tables\Tests\Unit;

use Illuminate\Support\Js;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * El contrato de la clave de fila, para los tres formatos que se usan en los
 * proyectos: entero autoincremental, UUID y ULID.
 *
 * No hace falta un modelo por formato porque para el motor sólo hay dos casos
 * —numérico y no numérico— y UUID y ULID son el mismo. Lo que estos tests fijan
 * es el contrato, que es lo que se rompe al «simplificar» una firma:
 *
 * 1. Las acciones de fila aceptan `string|int`, nunca `int`.
 * 2. El id llega al navegador por `Js::from()`, nunca interpolado a pelo.
 *
 * `ContactosTableTest` prueba lo mismo de extremo a extremo con un módulo real;
 * esto es la versión barata que cubre los formatos que ningún modelo usa (LDT-6).
 */
class ClaveDeFilaTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function clavesNoNumericas(): array
    {
        return [
            'uuid' => ['01a03718-dd2a-733e-95c4-c40f05eb9265'],
            'ulid' => ['01M0VHHQ97X12M3YCSJYCXAJF0'],
            // 26 dígitos: improbable en un ULID real, inevitable en cuanto
            // alguien numere con un id externo largo. Ver el test de abajo.
            'sólo dígitos' => ['01234567890123456789012345'],
        ];
    }

    /*
     * Falta aquí, a propósito, el caso que comprueba que las cuatro acciones de
     * fila estén tipadas `string|int`: mira las firmas de `HasSoftDeletes` por
     * reflexión, y ese trait es un complemento que vive en la aplicación, no en
     * el paquete. Se quedó en el sandbox, que es donde está lo que prueba.
     *
     * Lo que sí vive aquí es la mitad del mismo problema que sí es del motor:
     * que la clave llegue al navegador entrecomillada. Sin eso, el clic muere
     * en el cliente y las firmas no llegan a importar (LDT-6).
     */

    /**
     * Un id de texto llega al navegador entrecomillado.
     *
     * Livewire evalúa el contenido de `wire:click` como expresión, así que sin
     * comillas el clic muere en el cliente y no llega a las firmas de arriba.
     */
    #[DataProvider('clavesNoNumericas')]
    public function test_a_text_key_reaches_the_browser_quoted(string $clave): void
    {
        $this->assertSame("'{$clave}'", (string) Js::from($clave));
    }

    /**
     * Una clave entera viaja como número, así que `Js::from()` sirve para las dos
     * clases de tabla y no hay que elegir codificación por módulo.
     *
     * Respeta el tipo de PHP en vez de adivinar: en la vista el id sale del
     * modelo —`$row->id`—, así que una clave entera es `int` y llega como número.
     * Un `'12'` en texto se recita entrecomillado, y también es correcto:
     * `whereKey('12')` encuentra la misma fila.
     */
    public function test_an_integer_key_travels_as_a_number(): void
    {
        $this->assertSame('12', (string) Js::from(12));
        $this->assertSame("'12'", (string) Js::from('12'));
    }

    /**
     * El caso que justifica que `Js::from()` no sea opcional.
     *
     * UUID y ULID llevan letras o guiones, así que sin comillas JavaScript
     * revienta con un `SyntaxError` y el fallo se ve. Una clave de sólo dígitos
     * y muchos caracteres, no: JS la lee como número, pierde precisión y el
     * borrado apunta a una fila que no existe **en silencio**.
     */
    public function test_a_long_numeric_key_would_lose_precision_unquoted(): void
    {
        $clave = '01234567890123456789012345';

        // Así es como se rompía: el navegador recibe un número y lo redondea.
        $this->assertNotSame($clave, (string) (float) $clave);

        // Y así es como no: entrecomillado, sigue siendo el mismo texto.
        $this->assertSame("'{$clave}'", (string) Js::from($clave));
    }

    /** Los formatos que generan `HasUuids` y `HasUlids` no son numéricos. */
    public function test_the_generated_formats_are_never_numeric(): void
    {
        $this->assertFalse(is_numeric((string) Str::uuid7()));
        $this->assertFalse(is_numeric((string) Str::ulid()));
    }
}
