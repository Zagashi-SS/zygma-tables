<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasChildRows;
use Zygma\Tables\Concerns\HasSelection;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\Fixtures\Role;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Roles que despliegan a sus usuarios: la relación jerárquica más corta que
 * dan los fixtures. El total de «Rol» es un conteo, que es justo el número que
 * las hijas no pueden inflar.
 */
class TablaConHijas
{
    use HasChildRows, HasSelection, HasTable;

    /** @var array<string, Column>|null las de la hija, si el test las cambia */
    public ?array $hijasDeclaradas = null;

    public function pagina(): LengthAwarePaginator
    {
        return $this->paginateTable($this->applyTable(Role::query()));
    }

    /** @return array<string, mixed> */
    public function totales(): array
    {
        return $this->summarize($this->applyTable(Role::query()));
    }

    protected function columns(): array
    {
        return [
            Column::make('Rol', 'name')->sortable()->summarize('count'),
            Column::make('Creado', 'created_at'),
        ];
    }

    protected function childColumns(): array
    {
        return $this->hijasDeclaradas ?? [
            'name' => Column::make('Usuario', 'child.name'),
            'created_at' => Column::make('Correo', 'child.email'),
        ];
    }

    protected function childRelation(): string
    {
        return 'users';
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

/**
 * Una hija que el modelo esconde y su relación enseña, como las cuentas
 * eliminadas de la app de origen: `withoutGlobalScope()` y `onlyTrashed()` sobre
 * `deletedAccounts()` (LDT-133). Aquí el scope esconde a «ana».
 */
class UsuarioOculto extends User
{
    protected static function booted(): void
    {
        static::addGlobalScope('sin-ana', fn (Builder $query) => $query->where('name', '!=', 'ana'));
    }
}

class RolConOcultos extends Role
{
    public function todos(): HasMany
    {
        return $this->hasMany(UsuarioOculto::class, 'role_id')->withoutGlobalScope('sin-ana');
    }

    /**
     * Con su propio `select`, un subselect con binding y un orden por su
     * alias, como las cuentas de Personas en la app de origen (LDT-137).
     */
    public function conColumnas(): HasMany
    {
        return $this->todos()
            ->select('users.*')
            ->selectSub(Role::query()->select('name')->whereColumn('roles.id', 'users.role_id')->where('name', '!=', 'nadie'), 'rol')
            ->orderBy('rol');
    }
}

class TablaConOcultos extends TablaConHijas
{
    public string $relacion = 'todos';

    public function pagina(): LengthAwarePaginator
    {
        return $this->paginateTable($this->applyTable(RolConOcultos::query()));
    }

    protected function childRelation(): string
    {
        return $this->relacion;
    }
}

/**
 * Las filas hijas en el motor, sin aplicación alrededor (LDT-55).
 *
 * Lo que se fija aquí es lo que la tabla promete y las hijas no pueden romper:
 * el paginador y el pie siguen contando padres, abrir no cuesta una consulta
 * por fila, y la selección del padre alcanza a sus hijas menos las soltadas.
 * Los casos con componente montado —abrir, cerrar, buscar— viven en el
 * sandbox, en `FilasHijasTest`.
 */
class FilasHijasTest extends TestCase
{
    use RefreshDatabase;

    private Role $admin;

    private Role $editor;

    /** Tres roles: «admin» con cuatro usuarios, «editor» con dos, «lector» sin ninguno. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Role::create(['name' => 'admin']);
        $this->editor = Role::create(['name' => 'editor']);
        Role::create(['name' => 'lector']);

        foreach (['ana', 'beto', 'caro', 'dani'] as $nombre) {
            User::create(['name' => $nombre, 'email' => "{$nombre}@x.test", 'role_id' => $this->admin->id]);
        }

        foreach (['eva', 'fito'] as $nombre) {
            User::create(['name' => $nombre, 'email' => "{$nombre}@x.test", 'role_id' => $this->editor->id]);
        }
    }

    private function tabla(): TablaConHijas
    {
        $tabla = new TablaConHijas;
        $tabla->quantity = 2;

        return $tabla;
    }

    /** @return array<int, string> el SQL de cada consulta a la tabla de las hijas */
    private function consultasDeHijas(callable $accion): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $accion();

        $consultas = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return array_values(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'from "users"')));
    }

    /**
     * Abrir no cambia lo que la tabla cuenta: tres roles, dos por página, y un
     * pie de tres — con las cuatro hijas de «admin» ya cargadas debajo.
     */
    public function test_las_hijas_no_cuentan_en_el_paginador_ni_en_los_totales(): void
    {
        $tabla = $this->tabla();
        $tabla->toggleChildRows($this->admin->id);

        $pagina = $tabla->pagina();

        $this->assertSame(3, $pagina->total());
        $this->assertCount(2, $pagina->items());
        $this->assertSame(3, (int) $tabla->totales()['name']);

        // Y las hijas sí llegaron: si no, lo de arriba se cumpliría sin probar nada.
        $this->assertCount(4, $tabla->childRowsFor($pagina->getCollection()->firstWhere('id', $this->admin->id)));
    }

    /** Nada abierto, nada consultado: traerlas con el padre costaría las de toda la página. */
    public function test_sin_filas_abiertas_no_se_consultan_las_hijas(): void
    {
        $tabla = $this->tabla();

        $this->assertSame([], $this->consultasDeHijas(fn () => $tabla->pagina()));
    }

    /** Dos abiertas, una consulta: `load()` sobre la colección y no fila a fila. */
    public function test_varias_filas_abiertas_se_cargan_en_una_sola_consulta(): void
    {
        $tabla = $this->tabla();
        $tabla->toggleChildRows($this->admin->id);
        $tabla->toggleChildRows($this->editor->id);

        $pagina = null;
        $consultas = $this->consultasDeHijas(function () use ($tabla, &$pagina): void {
            $pagina = $tabla->pagina();
        });

        $this->assertCount(1, $consultas);

        $filas = $pagina->getCollection();
        $this->assertCount(4, $tabla->childRowsFor($filas->firstWhere('id', $this->admin->id)));
        $this->assertCount(2, $tabla->childRowsFor($filas->firstWhere('id', $this->editor->id)));
    }

    /**
     * Una columna de la hija que nombra una relación —`child.rol.name`— la trae
     * en la misma pasada. Sin esto cada hija la pedía al pintarse: un N+1 que
     * no se ve en pantalla (LDT-67).
     */
    public function test_las_relaciones_que_nombran_las_columnas_hijas_llegan_cargadas(): void
    {
        $tabla = $this->tabla();
        $tabla->hijasDeclaradas = [
            'name' => Column::make('Usuario', 'child.name'),
            'created_at' => Column::make('Rol', 'child.rol.name'),
        ];
        $tabla->toggleChildRows($this->admin->id);

        $hijas = $tabla->childRowsFor($tabla->pagina()->getCollection()->firstWhere('id', $this->admin->id));

        $this->assertCount(4, $hijas);
        $this->assertTrue($hijas->every(fn (User $hija): bool => $hija->relationLoaded('rol')));
    }

    /** Marcar «admin» alcanza a sus cuatro; soltar a una deja tres, y nada de «editor». */
    public function test_la_seleccion_del_padre_arrastra_a_sus_hijas_menos_las_soltadas(): void
    {
        $ana = User::query()->where('name', 'ana')->first();

        $tabla = $this->tabla();
        $tabla->selected = [(string) $this->admin->id];
        $tabla->toggleChildSelection($ana->id);

        $alcanzadas = $tabla->selectedChildQuery(Role::query())->pluck('name')->sort()->values()->all();

        $this->assertSame(['beto', 'caro', 'dani'], $alcanzadas);
        $this->assertFalse($tabla->isChildSelected($this->admin, $ana));
        $this->assertTrue($tabla->isChildSelected($this->admin, User::query()->where('name', 'beto')->first()));
    }

    /**
     * Soltar una hija y cerrar la fila no devuelve al padre a «todas»: la
     * exclusión sigue viva y la acción la respeta, así que la casilla tiene que
     * seguir diciéndolo con las hijas sin cargar.
     */
    public function test_un_padre_cerrado_con_una_hija_soltada_sigue_en_parcial(): void
    {
        $ana = User::query()->where('name', 'ana')->first();

        $tabla = $this->tabla();
        $tabla->selected = [(string) $this->admin->id, (string) $this->editor->id];
        $tabla->toggleChildRows($this->admin->id);
        $tabla->toggleChildSelection($ana->id);
        $tabla->toggleChildRows($this->admin->id);

        $filas = $tabla->pagina()->getCollection();

        $this->assertNull($tabla->childRowsFor($filas->firstWhere('id', $this->admin->id)));
        $this->assertSame('partial', $tabla->childSelectionState($filas->firstWhere('id', $this->admin->id)));
        $this->assertSame('all', $tabla->childSelectionState($filas->firstWhere('id', $this->editor->id)));
    }

    /**
     * La selección alcanza lo que la relación declara, no lo que el modelo da
     * a secas: «ana» sólo se ve a través de `todos()`, y una acción masiva sobre
     * las hijas la dejaba fuera (LDT-133).
     */
    public function test_la_seleccion_del_padre_respeta_las_restricciones_de_la_relacion(): void
    {
        $tabla = new TablaConOcultos;
        $tabla->selected = [(string) $this->admin->id];

        $alcanzadas = $tabla->selectedChildQuery(RolConOcultos::query())->pluck('name')->sort()->values()->all();

        $this->assertSame(['ana', 'beto', 'caro', 'dani'], $alcanzadas);
    }

    /**
     * Y la casilla del padre cerrado encuentra a la soltada aunque el modelo la
     * esconda. Abierta se veía bien; cerrada decía «todas» (LDT-133).
     */
    public function test_un_padre_cerrado_con_una_hija_que_el_modelo_esconde_sigue_en_parcial(): void
    {
        $ana = User::query()->where('name', 'ana')->first();

        $tabla = new TablaConOcultos;
        $tabla->quantity = 2;
        $tabla->selected = [(string) $this->admin->id];
        $tabla->toggleChildRows($this->admin->id);
        $tabla->toggleChildSelection($ana->id);
        $tabla->toggleChildRows($this->admin->id);

        $admin = $tabla->pagina()->getCollection()->firstWhere('id', $this->admin->id);

        $this->assertSame('partial', $tabla->childSelectionState($admin));
    }

    /**
     * Una relación con columnas propias no rompe la selección de hijas. Su
     * `select` ganaba a las columnas que el motor le pedía, y buscar las
     * soltadas reventaba con «Undefined property: stdClass::$foranea»; y su
     * orden viajaba al `count()` de las alcanzadas (LDT-137).
     */
    public function test_una_relacion_con_columnas_propias_no_rompe_la_seleccion_de_hijas(): void
    {
        $ana = User::query()->where('name', 'ana')->first();

        $tabla = new TablaConOcultos;
        $tabla->relacion = 'conColumnas';
        $tabla->quantity = 2;
        $tabla->selected = [(string) $this->admin->id];
        $tabla->toggleChildRows($this->admin->id);
        $tabla->toggleChildSelection($ana->id);
        $tabla->toggleChildRows($this->admin->id);

        $admin = $tabla->pagina()->getCollection()->firstWhere('id', $this->admin->id);

        $this->assertSame('partial', $tabla->childSelectionState($admin));
        $this->assertSame(3, $tabla->selectedChildQuery(RolConOcultos::query())->count());
    }

    /**
     * Con el padre sin marcar, la casilla de la hija no se puede pulsar: una
     * hija marcada sola no cabe en el estado, y pulsarla apuntaba una exclusión
     * que aparecía al marcar después al padre.
     */
    public function test_la_hija_de_un_padre_sin_marcar_no_se_puede_marcar(): void
    {
        $html = function (array $seleccion): string {
            $tabla = $this->tabla();
            $tabla->toggleChildRows($this->admin->id);
            $tabla->selected = $seleccion;
            $filas = $tabla->pagina();

            return Blade::render(
                '<x-zygma-table :headers="$headers" :rows="$rows" selectable :selected="$selected" '
                .':child-headers="$childHeaders" :child-rows="$childRows" :child-selected="$childSelected" />',
                [
                    'headers' => array_map(fn (Column $c): array => $c->toHeader(), [Column::make('Rol', 'name')]),
                    'rows' => $filas,
                    'selected' => $seleccion,
                    'childHeaders' => ['name' => Column::make('Usuario', 'child.name')->toHeader()],
                    'childRows' => fn (Role $row) => $tabla->childRowsFor($row),
                    'childSelected' => fn (Role $padre, User $hija) => $tabla->isChildSelected($padre, $hija),
                ],
            );
        };

        $casillas = fn (string $html): array => preg_match_all('/<input[^>]*toggleChildSelection[^>]*>/s', $html, $m) ? $m[0] : [];

        $sinMarcar = $casillas($html([]));
        $this->assertCount(4, $sinMarcar);
        $this->assertStringContainsString('disabled', $sinMarcar[0]);

        $marcado = $casillas($html([(string) $this->admin->id]));
        $this->assertStringNotContainsString('disabled', $marcado[0]);
        $this->assertStringContainsString('checked', $marcado[0]);
    }

    /**
     * Desplegar no es un salto: las filas del bloque llevan la marca de su
     * padre, que es lo que el chevrón apaga con `data-saliendo` antes de pedir
     * al servidor que las quite. Con `wire:click` directo desaparecían de golpe.
     */
    public function test_las_hijas_salen_con_su_transicion_antes_de_quitarse(): void
    {
        $tabla = $this->tabla();
        $tabla->toggleChildRows($this->admin->id);

        $html = Blade::render(
            '<x-zygma-table :headers="$headers" :rows="$rows" :child-headers="$childHeaders" :child-rows="$childRows" />',
            [
                'headers' => array_map(fn (Column $c): array => $c->toHeader(), [Column::make('Rol', 'name')]),
                'rows' => $tabla->pagina(),
                'childHeaders' => ['name' => Column::make('Usuario', 'child.name')->toHeader()],
                'childRows' => fn (Role $row) => $tabla->childRowsFor($row),
            ],
        );

        // Los dos márgenes, la cabecera y una fila por hija.
        $this->assertGreaterThanOrEqual(4, substr_count($html, 'data-hija-de="'.$this->admin->id.'"'));
        $this->assertStringNotContainsString('wire:click="toggleChildRows', $html);
        $this->assertStringContainsString("setAttribute('data-saliendo', '')", $html);
        $this->assertStringContainsString('$wire.toggleChildRows(clave)', $html);

        $css = file_get_contents(__DIR__.'/../../resources/css/_hijas.css');
        $this->assertStringContainsString('[data-hija-de][data-saliendo]', $css);
        $this->assertStringContainsString('animation: zygma-table-hija-entra 180ms ease-out backwards', $css);
    }

    /**
     * Casilla, chevrón y nombre se leen como una sola pieza: las columnas
     * prefijas miden su control más 8px y la primera columna arranca a 8px de
     * ellas. Con los anchos de antes quedaban a 16 y 20px.
     */
    public function test_casilla_y_chevron_van_juntos_al_nombre(): void
    {
        $tabla = $this->tabla();

        $html = Blade::render(
            '<x-zygma-table :headers="$headers" :rows="$rows" selectable :selected="[]" :child-headers="$childHeaders" :child-rows="$childRows" />',
            [
                'headers' => array_map(fn (Column $c): array => $c->toHeader(), [Column::make('Rol', 'name')]),
                'rows' => $tabla->pagina(),
                'childHeaders' => ['name' => Column::make('Usuario', 'child.name')->toHeader()],
                'childRows' => fn (Role $row) => $tabla->childRowsFor($row),
            ],
        );

        $this->assertStringContainsString('data-seleccion class="w-8 px-2', $html);
        $this->assertStringContainsString('data-despliegue class="w-6 px-0', $html);
        $this->assertStringNotContainsString('w-10 px-3', $html);

        $css = file_get_contents(__DIR__.'/../../resources/css/_prefijas.css');
        $this->assertStringContainsString(':is([data-seleccion], [data-despliegue]) + :is(td, th):not([data-despliegue])', $css);
    }

    /**
     * El bloque pesa menos que la fila que lo abre: franjas de 2px y cabecera
     * baja. Y cada superficie es una variable, para que la app ponga su
     * paleta sin pisar las reglas del paquete.
     */
    public function test_el_bloque_es_ligero_y_su_paleta_se_puede_cambiar(): void
    {
        $tabla = $this->tabla();
        $tabla->toggleChildRows($this->admin->id);

        $html = Blade::render(
            '<x-zygma-table :headers="$headers" :rows="$rows" :child-headers="$childHeaders" :child-rows="$childRows" />',
            [
                'headers' => array_map(fn (Column $c): array => $c->toHeader(), [Column::make('Rol', 'name')]),
                'rows' => $tabla->pagina(),
                'childHeaders' => ['name' => Column::make('Usuario', 'child.name')->toHeader()],
                'childRows' => fn (Role $row) => $tabla->childRowsFor($row),
            ],
        );

        $this->assertSame(2, substr_count($html, 'class="h-0.5 p-0"'));
        $this->assertStringContainsString('py-1.5 text-[0.6875rem]', $html);

        $css = file_get_contents(__DIR__.'/../../resources/css/_hijas.css');
        foreach (['--zygma-table-hija-margen', '--zygma-table-hija-cabecera', '--zygma-table-hija-rotulo', '--zygma-table-hija-fila', '--zygma-table-hija-par'] as $variable) {
            $this->assertStringContainsString('var('.$variable, str_replace(["(\n    ", "(\n"], '(', $css), $variable);
        }
    }

    /**
     * Marcada no se rellena: el padre y sus hijas marcadas llevan la barra de
     * `data-marcada` y ningún tinte, que translúcido partía el bloque en dos
     * colores. Y sin acciones no hay botón de masivas que abra un menú vacío.
     */
    public function test_marcada_lleva_barra_y_sin_acciones_no_hay_masivas(): void
    {
        $tabla = $this->tabla();
        $tabla->selected = [(string) $this->admin->id];
        $tabla->toggleChildRows($this->admin->id);

        $html = Blade::render(
            '<x-zygma-table :headers="$headers" :rows="$rows" selectable :selected="$selected" '
            .':child-headers="$childHeaders" :child-rows="$childRows" :child-selected="$childSelected" />',
            [
                'headers' => array_map(fn (Column $c): array => $c->toHeader(), [Column::make('Rol', 'name')]),
                'rows' => $tabla->pagina(),
                'selected' => [(string) $this->admin->id],
                'childHeaders' => ['name' => Column::make('Usuario', 'child.name')->toHeader()],
                'childRows' => fn (Role $row) => $tabla->childRowsFor($row),
                'childSelected' => fn (Role $padre, User $hija) => $tabla->isChildSelected($padre, $hija),
            ],
        );

        $this->assertStringNotContainsString('bg-primary-50/60', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'data-marcada'));

        $sinAcciones = Blade::render('<x-ui.table.selection :count="1" :total="5" />');
        $conAcciones = Blade::render('<x-ui.table.selection :count="1" :total="5"><button>Borrar</button></x-ui.table.selection>');

        $this->assertStringNotContainsString(__('zygma-tables::table.bulk'), $sinAcciones);
        $this->assertStringContainsString(__('zygma-tables::table.bulk'), $conAcciones);
    }

    /**
     * La hija comparte la rejilla del padre, así que no puede traer una columna
     * que el padre no tiene: se perdería sin aviso, porque la vista recorre las
     * del padre y nunca llega a ella.
     */
    public function test_una_columna_hija_sin_columna_del_padre_revienta(): void
    {
        $tabla = $this->tabla();
        $tabla->hijasDeclaradas = ['email' => Column::make('Correo', 'child.email')];

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('«email»');

        $tabla->childHeaders();
    }

    /**
     * Buscar cierra lo abierto y olvida lo soltado: la selección acaba de
     * vaciarse, y una exclusión sin selección sólo sirve para aparecer después
     * sobre un padre que se marque con otro filtro.
     */
    public function test_cambiar_el_conjunto_cierra_las_filas_y_olvida_las_soltadas(): void
    {
        $tabla = $this->tabla();
        $tabla->toggleChildRows($this->admin->id);
        $tabla->toggleChildSelection('7');

        $tabla->updating('search', 'otra cosa');

        $this->assertSame([], $tabla->openChildRows);
        $this->assertSame([], $tabla->excludedChildren);
    }
}
