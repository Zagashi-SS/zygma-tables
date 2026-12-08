<?php

declare(strict_types=1);

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Tabla con una faceta: un filtro que además dice cuántas filas hay detrás de
 * cada valor antes de elegirlo.
 *
 * «Estado» es la faceta y cuenta por su propio índice. «Notas» es un filtro
 * normal, y está para que se vea que los demás filtros SÍ acotan la cuenta
 * mientras la faceta no se acota a sí misma.
 */
class FacetadaTable
{
    use HasTable;

    public string $filterStatus = '';

    public string $filterNotas = '';

    /** @param  Builder<User>  $query */
    public function contar(Builder $query): array
    {
        return $this->facetCounts($query);
    }

    public function laFaceta(): ?Filter
    {
        return $this->faceta();
    }

    protected function columns(): array
    {
        return [Column::make('Nombre', 'name')->sortable()];
    }

    protected function filters(): array
    {
        return [
            Filter::make('Estado', 'status')
                ->faceta()
                ->using(fn (Builder $q, string $v) => $q->where('status', $v)),
            Filter::make('Notas', 'notas')
                ->using(fn (Builder $q, string $v) => $q->where('notas', $v)),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }
}

/** Sin faceta: el caso normal, y el que no debe consultar nada. */
class SinFacetaTable
{
    use HasTable;

    public string $filterStatus = '';

    /** @param  Builder<User>  $query */
    public function contar(Builder $query): array
    {
        return $this->facetCounts($query);
    }

    public function laFaceta(): ?Filter
    {
        return $this->faceta();
    }

    protected function columns(): array
    {
        return [Column::make('Nombre', 'name')];
    }

    protected function filters(): array
    {
        return [Filter::make('Estado', 'status')->using(fn (Builder $q, string $v) => $q->where('status', $v))];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }
}

/** Dos facetas: el descuido que no se puede resolver eligiendo una. */
class DosFacetasTable
{
    use HasTable;

    public function laFaceta(): ?Filter
    {
        return $this->faceta();
    }

    protected function columns(): array
    {
        return [Column::make('Nombre', 'name')];
    }

    protected function filters(): array
    {
        return [
            Filter::make('Estado', 'status')->faceta()->using(fn (Builder $q, $v) => $q),
            Filter::make('Notas', 'notas')->faceta()->using(fn (Builder $q, $v) => $q),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }
}

/**
 * El rail de facetas, del lado del motor.
 *
 * Lo que se prueba aquí es la CUENTA, que es lo único del rail que puede estar
 * mal sin verse: una lista de valores con números al lado se lee como cierta
 * aunque los números no lo sean.
 */
class FacetaTest extends TestCase
{
    private function sembrar(): void
    {
        foreach ([
            ['name' => 'Ana', 'status' => 'activo', 'notas' => 'x'],
            ['name' => 'Bea', 'status' => 'activo', 'notas' => 'y'],
            ['name' => 'Ciro', 'status' => 'activo', 'notas' => 'x'],
            ['name' => 'Dani', 'status' => 'inactivo', 'notas' => 'x'],
            ['name' => 'Eva', 'status' => null, 'notas' => 'x'],
        ] as $fila) {
            User::query()->create($fila);
        }
    }

    public function test_cuenta_las_filas_de_cada_valor(): void
    {
        $this->sembrar();

        $conteos = (new FacetadaTable)->contar(User::query());

        $this->assertSame(3, $conteos['activo']);
        $this->assertSame(1, $conteos['inactivo']);
    }

    /**
     * El valor nulo vuelve con la clave vacía, que es como PHP traduce el `NULL`
     * de la base. Sin esto, las filas sin valor desaparecen del rail **y su
     * número no aparece en ningún sitio**: la suma de la lista no cuadra con el
     * total y nadie sabe dónde está la diferencia.
     */
    public function test_las_filas_sin_valor_tambien_se_cuentan(): void
    {
        $this->sembrar();

        $conteos = (new FacetadaTable)->contar(User::query());

        $this->assertArrayHasKey('', $conteos);
        $this->assertSame(1, $conteos['']);
        $this->assertSame(5, array_sum($conteos), 'La suma del rail tiene que dar el total.');
    }

    /**
     * La faceta NO se acota a sí misma.
     *
     * Con ella aplicada, el valor elegido enseñaría su total y los demás un
     * cero — y entonces el rail deja de servir para lo único que sirve, que es
     * cambiar de valor sabiendo a dónde vas.
     */
    public function test_la_faceta_no_se_cuenta_a_si_misma(): void
    {
        $this->sembrar();

        $tabla = new FacetadaTable;
        $tabla->filterStatus = 'inactivo';

        $conteos = $tabla->contar(User::query());

        $this->assertSame(3, $conteos['activo'], 'Elegir un valor puso los demás a cero: el rail deja de poder compararse.');
        $this->assertSame(1, $conteos['inactivo']);
    }

    /** Pero los DEMÁS filtros sí: el rail describe lo que hay dentro de lo ya acotado. */
    public function test_los_demas_filtros_si_acotan_la_cuenta(): void
    {
        $this->sembrar();

        $tabla = new FacetadaTable;
        $tabla->filterNotas = 'y';

        $conteos = $tabla->contar(User::query());

        $this->assertSame(1, $conteos['activo']);
        $this->assertArrayNotHasKey('inactivo', $conteos);
    }

    public function test_sin_faceta_declarada_no_hay_cuenta(): void
    {
        $this->sembrar();

        $tabla = new SinFacetaTable;

        $this->assertNull($tabla->laFaceta());
        $this->assertSame([], $tabla->contar(User::query()));
    }

    public function test_dos_facetas_revientan_en_vez_de_elegir_una(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Dos filtros declaran ->faceta()');

        (new DosFacetasTable)->laFaceta();
    }

    public function test_la_clave_de_cuenta_cae_al_indice_del_filtro(): void
    {
        $this->assertSame('status', Filter::make('Estado', 'status')->faceta()->claveDeFaceta());
    }

    /**
     * Y se puede declarar distinta, que es el caso real: se acota por el id de
     * una relación y se rotula con su nombre. Agrupar por el índice contaría
     * por una columna que no existe, y eso es un error de SQL en ejecución.
     */
    public function test_la_clave_de_cuenta_puede_ser_otra_columna(): void
    {
        $this->assertSame('profile_id', Filter::make('Perfil', 'perfil')->faceta('profile_id')->claveDeFaceta());
    }
}
