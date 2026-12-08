<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasInlineEditing;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;

/**
 * Las opciones del Estado dependen del nombre de la fila, como el Producto
 * del Banco en la captura: Ana sólo puede estar activa.
 */
class TablaDePegado extends Component
{
    use HasInlineEditing, HasTable;

    protected function columns(): array
    {
        return [
            Column::make('Nombre', 'name')->editable('text', 'required|max:20')->sharedInRowGroup(),
            Column::make('Estado', 'status')->editable('select', 'nullable', options: fn (User $usuario): array => $usuario->name === 'Ana'
                ? ['activo' => 'Activo']
                : ['baja' => 'De baja']),
            Column::make('Precio', 'price')->editable('number', 'nullable'),
            Column::make('Correo', 'email'),
        ];
    }

    protected function baseQuery(): Builder
    {
        return User::query()->where('sku', 'visible');
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

/** Una captura: crea las filas que no caben, con un tope de una por pegado. */
class TablaQueCreaFilas extends TablaDePegado
{
    protected function createRows(int $count): array
    {
        return [User::create(['name' => '', 'sku' => 'visible'])->id];
    }
}

/**
 * Pegar un bloque de una hoja de cálculo (LDT-118): cada celda pasa por las
 * puertas de `updateCell()`, y la que no pasa se marca sin frenar el resto.
 *
 * Con Livewire montado, como `BarraDeLaTarjetaTest`: los errores van a la
 * bolsa del componente sin lanzar, y fuera de Livewire no hay bolsa.
 */
class PegarUnBloqueTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), LivewireServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
    }

    private User $ana;

    private User $beto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->setLocale('es');
        $this->ana = User::create(['name' => 'Ana', 'sku' => 'visible', 'status' => 'activo']);
        $this->beto = User::create(['name' => 'Beto', 'sku' => 'visible', 'status' => 'baja']);
    }

    public function test_cada_celda_se_lee_como_tecleada_y_se_guarda(): void
    {
        $this->pegar([
            ['keys' => [$this->ana->id], 'index' => 'price', 'text' => '10.5'],
            ['keys' => [$this->beto->id], 'index' => 'status', 'text' => 'de baja'],
        ])->assertHasNoErrors();

        $this->assertEquals(10.5, $this->ana->fresh()->price);
        $this->assertSame('baja', $this->beto->fresh()->status);
    }

    public function test_las_opciones_de_la_fila_se_leen_con_lo_que_se_acaba_de_pegar_a_su_izquierda(): void
    {
        $this->pegar([
            ['keys' => [$this->ana->id], 'index' => 'name', 'text' => 'Carla'],
            ['keys' => [$this->ana->id], 'index' => 'status', 'text' => 'De baja'],
        ])->assertHasNoErrors();

        $this->assertSame(['Carla', 'baja'], [$this->ana->fresh()->name, $this->ana->fresh()->status]);
    }

    public function test_lo_que_no_casa_se_marca_en_su_celda_y_no_frena_el_resto(): void
    {
        $fuera = User::create(['name' => 'Oculta', 'sku' => 'oculto']);

        $errores = $this->pegar([
            ['keys' => [$this->ana->id], 'index' => 'status', 'text' => 'Tía'],
            ['keys' => [$this->ana->id], 'index' => 'price', 'text' => 'abc'],
            ['keys' => [$fuera->id], 'index' => 'price', 'text' => '1'],
            ['keys' => [$this->beto->id], 'index' => 'price', 'text' => '5'],
        ])->errors();

        $this->assertSame('“Tía” no está entre las opciones de Estado.', $errores->first("cells.{$this->ana->id}.status"));
        $this->assertTrue($errores->has("cells.{$this->ana->id}.price"));
        $this->assertSame(__('zygma-tables::table.cell_row_gone'), $errores->first("cells.{$fuera->id}.price"));
        $this->assertEquals(5, $this->beto->fresh()->price);
    }

    public function test_lo_que_se_guarda_olvida_el_error_de_antes(): void
    {
        $this->pegar([['keys' => [$this->ana->id], 'index' => 'price', 'text' => 'abc']])
            ->assertHasErrors("cells.{$this->ana->id}.price")
            ->call('pasteCells', [['keys' => [$this->ana->id], 'index' => 'price', 'text' => '7']])
            ->assertHasNoErrors();
    }

    public function test_una_celda_combinada_se_guarda_en_todo_su_grupo(): void
    {
        $otra = User::create(['name' => 'Ana', 'sku' => 'visible']);

        $this->pegar([['keys' => [$this->ana->id, $otra->id], 'index' => 'name', 'text' => 'Ana López']])->assertHasNoErrors();

        $this->assertSame(['Ana López', 'Ana López'], [$this->ana->fresh()->name, $otra->fresh()->name]);
    }

    /** A una columna que no se edita sólo se llega manipulando la petición: nada se guarda. */
    public function test_una_columna_que_no_se_edita_no_deja_pegar_nada(): void
    {
        $this->pegar([
            ['keys' => [$this->ana->id], 'index' => 'price', 'text' => '9'],
            ['keys' => [$this->ana->id], 'index' => 'email', 'text' => 'otro@x.test'],
        ])->assertForbidden();

        $this->assertNull($this->ana->fresh()->price);
    }

    public function test_varias_claves_solo_en_una_columna_de_grupo(): void
    {
        $this->pegar([['keys' => [$this->ana->id, $this->beto->id], 'index' => 'price', 'text' => '1']])->assertForbidden();

        $this->assertNull($this->ana->fresh()->price);
    }

    public function test_una_tabla_que_no_crea_filas_no_pega_las_que_sobran(): void
    {
        $this->pegar([], [[['index' => 'name', 'text' => 'Carla']]])->assertReturned([]);

        $this->assertSame(2, User::query()->count());
    }

    /** Pide dos, la tabla crea una: la otra sobra, y la vista lo avisa con lo que devuelve. */
    public function test_las_filas_que_no_caben_van_a_las_que_crea_la_tabla(): void
    {
        $prueba = Livewire::test(TablaQueCreaFilas::class)->call('pasteCells', [], [
            [['index' => 'name', 'text' => 'Carla'], ['index' => 'price', 'text' => '3']],
            [['index' => 'name', 'text' => 'Dalia']],
        ]);

        $nueva = User::query()->latest('id')->first();
        $prueba->assertReturned([(string) $nueva->id]);
        $this->assertSame('Carla', $nueva->name);
        $this->assertEquals(3, $nueva->price);
    }

    public function test_una_columna_que_no_se_edita_en_una_fila_nueva_no_crea_nada(): void
    {
        Livewire::test(TablaQueCreaFilas::class)
            ->call('pasteCells', [], [[['index' => 'email', 'text' => 'otro@x.test']]])
            ->assertForbidden();

        $this->assertSame(2, User::query()->count());
    }

    /**
     * @param  array<int, array{keys: array<int, int>, index: string, text: string}>  $celdas
     * @param  array<int, array<int, array{index: string, text: string}>>  $nuevas
     */
    private function pegar(array $celdas, array $nuevas = []): Testable
    {
        return Livewire::test(TablaDePegado::class)->call('pasteCells', $celdas, $nuevas);
    }
}
