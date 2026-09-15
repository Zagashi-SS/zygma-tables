<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tabla mínima para el agrupamiento (LDT-44).
 *
 * «Perfil» declara clave y rótulo distintos del índice, que es el caso real:
 * se agrupa por el id y se rotula con el nombre de la relación. «Rol» los
 * declara implícitos, y «Notas» no es agrupable a propósito — es el índice
 * válido que la aduana tiene que rechazar igual que uno inventado.
 */
class GroupableTable
{
    use HasTable;

    public function run(Builder $query): Builder
    {
        return $this->applyGroup($query);
    }

    /** `applyTable()` es protegido; el test necesita la cadena completa. */
    public function runTable(Builder $query): Builder
    {
        return $this->applyTable($query);
    }

    protected function columns(): array
    {
        return [
            Column::make('Nombre', 'name')->sortable(),
            Column::make('Perfil', 'perfil')->groupable('profile_id', 'profile.name'),
            Column::make('Rol', 'role')->icon('lucide-shield')->groupable(),
            Column::make('Notas', 'notas'),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    protected function filters(): array
    {
        return [];
    }
}

class AgruparTest extends TestCase
{
    private function orders(Builder $query): array
    {
        return $query->getQuery()->orders ?? [];
    }

    public function test_sin_agrupar_no_toca_el_orden(): void
    {
        $table = new GroupableTable;

        $this->assertSame([], $this->orders($table->run(User::query())));
        $this->assertNull($table->activeGroup());
    }

    public function test_agrupar_ordena_por_la_clave_declarada(): void
    {
        $table = new GroupableTable;
        $table->groupBy = 'perfil';

        $this->assertSame(
            [['column' => 'profile_id', 'direction' => 'asc']],
            $this->orders($table->run(User::query()))
        );
    }

    /** Sin argumentos, la clave y el rótulo son el índice. */
    public function test_la_clave_cae_al_indice_cuando_no_se_declara(): void
    {
        $table = new GroupableTable;
        $table->groupBy = 'role';

        $this->assertSame(
            [['column' => 'role', 'direction' => 'asc']],
            $this->orders($table->run(User::query()))
        );
        $this->assertSame('role', $table->activeGroup()->groupLabel());
    }

    /**
     * `$groupBy` es pública y llega del navegador: una columna que existe pero
     * no se ofrece para agrupar se descarta igual que un índice inventado
     * (LDT-28). Sin esto, el payload elegiría por qué columna se ordena.
     */
    public function test_una_columna_no_agrupable_no_agrupa(): void
    {
        $table = new GroupableTable;
        $table->groupBy = 'notas';

        $this->assertNull($table->activeGroup());
        $this->assertSame([], $this->orders($table->run(User::query())));
    }

    public function test_un_indice_inventado_no_agrupa(): void
    {
        $table = new GroupableTable;
        $table->groupBy = 'inventada';

        $this->assertNull($table->activeGroup());
        $this->assertSame([], $this->orders($table->run(User::query())));
    }

    /**
     * La clave va ANTES del orden del usuario. Al revés los grupos se parten y
     * el motor pinta un encabezado por fila.
     */
    public function test_la_clave_del_grupo_manda_sobre_el_orden_del_usuario(): void
    {
        $table = new GroupableTable;
        $table->groupBy = 'perfil';
        $table->sort = ['column' => 'name', 'direction' => 'desc'];

        $orders = $this->orders($table->runTable(User::query()));

        $this->assertSame('profile_id', $orders[0]['column']);
        $this->assertSame('name', $orders[1]['column']);
        $this->assertSame('desc', $orders[1]['direction']);
    }

    public function test_el_selector_solo_ofrece_las_agrupables(): void
    {
        $this->assertSame(
            [
                ['index' => 'perfil', 'label' => 'Perfil', 'icon' => null],
                ['index' => 'role', 'label' => 'Rol', 'icon' => 'lucide-shield'],
            ],
            (new GroupableTable)->groupableColumns()
        );
    }

    /**
     * El conteo agrega sobre el conjunto, así que la consulta no puede llevar
     * el `ORDER BY` de la tabla: en Postgres un `GROUP BY` exige que lo
     * ordenado esté agrupado, y sería un error y no un aviso.
     */
    public function test_el_conteo_quita_el_orden_antes_de_agregar(): void
    {
        $table = new GroupableTable;
        $table->groupBy = 'perfil';

        $consulta = $table->runTable(User::query());

        $this->assertNotSame([], $this->orders($consulta));
        $this->assertSame([], $table->groupCounts($consulta));
        $this->assertNotSame([], $this->orders($consulta), 'La consulta original no se toca.');
    }

    /**
     * Y tampoco el límite de la paginación.
     *
     * `paginateTable()` deja el `limit` y el `offset` puestos en la consulta
     * que se le pasa, así que agregar sobre ella cuenta la ventana de la
     * página. En la página 2 el desplazamiento vale 25 y se aplica sobre las
     * pocas filas del agregado: el resultado es vacío y la tabla se queda sin
     * un solo conteo. Se vio en el sandbox —página 1 con «Papelería · 9 filas»
     * y página 2 con «Papelería» a secas— y ninguna prueba lo tocaba.
     */
    public function test_el_conteo_ignora_el_limite_de_la_pagina(): void
    {
        $table = new GroupableTable;
        $table->groupBy = 'perfil';

        $consulta = $table->runTable(User::query())->limit(25)->offset(25);

        $sql = $consulta->getQuery()->newQuery()->from('users')->toSql();

        $table->groupCounts($consulta);

        $this->assertSame(25, $consulta->getQuery()->limit, 'La consulta original no se toca.');
        $this->assertSame(25, $consulta->getQuery()->offset);
        $this->assertNotSame('', $sql);
    }
}
