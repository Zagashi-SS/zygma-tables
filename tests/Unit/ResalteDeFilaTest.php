<?php

declare(strict_types=1);

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

/**
 * Señalar UNA fila al llegar desde fuera.
 *
 * Sirve para cuando se entra a la tabla por un enlace que ya sabe cuál importa:
 * un aviso, un «acabas de crear esto», el resultado de una búsqueda externa.
 * Sin esto, el enlace deja al usuario delante de diez filas iguales.
 *
 * Es un gesto de LLEGADA y no un estado, y por eso el motor solo pone la clase:
 * que late dos veces y se apaga lo decide el CSS, y que el parámetro no
 * sobreviva a un refresco es cosa de quien pasa la clave.
 */
class ResalteDeFilaTest extends TestCase
{
    private const CLASE = 'zygma-table-fila-resaltada';

    /** @param array<string, mixed> $extra */
    private function render(array $extra = []): string
    {
        $filas = collect([
            tap(new User, fn (User $u) => $u->forceFill(['id' => 1, 'name' => 'Primera'])),
            tap(new User, fn (User $u) => $u->forceFill(['id' => 2, 'name' => 'Segunda'])),
        ]);

        $atributos = isset($extra['highlight'])
            ? ' :highlight="$highlight"'
            : '';

        return Blade::render(
            "<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\"{$atributos}>\n"
            ."@cell('name', \$row)\n{{ \$row->name }}\n@endcell\n"
            .'</x-zygma-table>',
            [
                'headers' => [Column::make('Nombre', 'name')->cell()->toHeader()],
                'rows' => $filas,
            ] + $extra,
        );
    }

    public function test_sin_clave_ninguna_fila_se_resalta(): void
    {
        $this->assertStringNotContainsString(self::CLASE, $this->render());
    }

    public function test_la_fila_de_esa_clave_se_resalta(): void
    {
        $html = $this->render(['highlight' => 2]);

        $this->assertSame(1, substr_count($html, self::CLASE), 'debería resaltarse una sola fila');
    }

    /**
     * Y se compara como texto.
     *
     * Las claves de los proyectos que lo consumen son enteros, uuid y ulid. Con
     * `==`, un uuid que empieza por dígitos se compara contra un entero por su
     * valor numérico y resalta la fila equivocada sin avisar de nada.
     */
    public function test_una_clave_que_no_es_de_nadie_no_resalta_nada(): void
    {
        $html = $this->render(['highlight' => '01a03718-dd2a-733e-95c4-c40f05eb9265']);

        $this->assertStringNotContainsString(self::CLASE, $html);
    }
}
