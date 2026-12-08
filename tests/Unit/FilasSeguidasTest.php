<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

/**
 * Las filas seguidas de un mismo grupo (LDT-104): las cuentas de una persona,
 * juntas y sin fila de encabezado.
 */
class FilasSeguidasTest extends TestCase
{
    /**
     * Ana sola, dos de Beto, Carla sola y dos filas sin clave. Las de Beto
     * forman un grupo: su nombre, que es de todo el grupo, va en una sola
     * celda que abarca las dos (LDT-106), y el correo en cada una. La segunda
     * lleva una copia del nombre para las fichas. El filete las enmarca
     * —arriba de la primera y arriba de Carla— y las sueltas no lo llevan. Una
     * clave `null` no se junta con nadie, ni con otra `null`.
     */
    public function test_las_seguidas_con_la_misma_clave_forman_un_grupo(): void
    {
        $rows = collect(['Ana', 'Beto', 'Beto', 'Carla', 'Sola', 'Sola'])->map(function (string $nombre, int $i): User {
            $fila = new User(['name' => $nombre, 'email' => "{$i}@x.test"]);
            $fila->id = $i + 1;

            return $fila;
        });

        $html = Blade::render('<x-zygma-table :headers="$headers" :rows="$rows" :row-group="$clave" />', [
            'headers' => [
                Column::make('Nombre', 'name')->sharedInRowGroup()->toHeader(),
                Column::make('Correo', 'email')->toHeader(),
            ],
            'rows' => $rows,
            'clave' => fn (User $fila): ?string => $fila->name === 'Sola' ? null : $fila->name,
        ]);

        // Sólo la segunda de Beto sigue un grupo.
        $this->assertSame(1, substr_count($html, 'data-sigue'));
        // Una celda combinada para el nombre de Beto, que cubre sus dos filas,
        // y la copia de la segunda para las fichas.
        $this->assertSame(1, substr_count($html, 'rowspan="2"'));
        $this->assertMatchesRegularExpression('/rowspan="2" data-cubre="2 3"/', $html);
        $this->assertSame(1, substr_count($html, 'data-copia'));
        $this->assertSame(2, substr_count($html, 'Beto'));
        // El filete, arriba de la primera de Beto y arriba de Carla.
        $this->assertSame(2, substr_count($html, 'zygma-table-corte-filas'));
    }

    /** Sin `row-group`, nada cambia. */
    public function test_sin_clave_no_hay_grupos(): void
    {
        $fila = new User(['name' => 'Ana']);
        $fila->id = 1;

        $html = Blade::render('<x-zygma-table :headers="$headers" :rows="$rows" />', [
            'headers' => [Column::make('Nombre', 'name')->sharedInRowGroup()->toHeader()],
            'rows' => collect([$fila, $fila]),
        ]);

        $this->assertStringNotContainsString('data-sigue', $html);
        $this->assertStringNotContainsString('zygma-table-corte-filas', $html);
    }
}
