<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasInlineEditing;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Una tabla de usuarios donde sólo se ven los de `sku = visible`: el alcance
 * que una edición no puede saltarse.
 */
class TablaEditable extends Component
{
    use HasInlineEditing, HasTable;

    /** El modelo de la consulta, si el test necesita otro. */
    public ?User $modelo = null;

    protected function columns(): array
    {
        return [
            Column::make('Nombre', 'name')->editable('text', 'required|max:20'),
            Column::make('Estado', 'status')->editable('select', options: ['activo' => 'Activo', 'baja' => 'De baja']),
            Column::make('Precio', 'price')->editable('number', 'nullable', can: 'editar precios'),
            Column::make('Notas', 'notas')->editable()->hiddenIf(fn (): bool => true),
            Column::make('Correo', 'email'),
        ];
    }

    protected function baseQuery(): Builder
    {
        return ($this->modelo ?? new User)->newQuery()->where('sku', 'visible');
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }
}

/** La misma tabla, con un nombre que no se edita en las filas de baja (LDT-102). */
class TablaConFilasFijas extends TablaEditable
{
    protected function columns(): array
    {
        return [
            Column::make('Nombre', 'name')->editable('text', 'required|max:20')
                ->editableIf(fn (User $usuario): bool => $usuario->status !== 'baja'),
        ];
    }
}

/** Un Estado con las opciones de cada fila: Ana sólo puede estar activa (LDT-105). */
class TablaConOpcionesPorFila extends TablaEditable
{
    protected function columns(): array
    {
        return [
            Column::make('Estado', 'status')->editable('select', 'nullable', options: fn (User $usuario): array => $usuario->name === 'Ana'
                ? ['activo' => 'Activo']
                : ['baja' => 'De baja']),
        ];
    }
}

/** Un nombre que es de todo el grupo de filas, que no se edita en las de baja (LDT-107). */
class TablaConGrupo extends TablaEditable
{
    protected function columns(): array
    {
        return [
            Column::make('Nombre', 'name')->editable('text', 'required|max:20')->sharedInRowGroup()
                ->editableIf(fn (User $usuario): bool => $usuario->status !== 'baja'),
            Column::make('Estado', 'status')->editable('select', options: ['activo' => 'Activo', 'baja' => 'De baja']),
        ];
    }
}

/**
 * La edición en línea en el motor, sin vista (LDT-69).
 *
 * Cada caso es una de las puertas de `updateCell()`: lo que se fija aquí es que
 * ninguna se puede saltar desde el cliente, y que lo que no se guarda lo dice.
 */
class EdicionEnLineaTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = User::create(['name' => 'Ana', 'email' => 'ana@x.test', 'sku' => 'visible', 'status' => 'activo']);

        Gate::define('editar precios', fn (?object $usuario = null): bool => false);
    }

    public function test_guarda_el_valor_de_una_columna_editable(): void
    {
        $this->assertTrue((new TablaEditable)->updateCell($this->ana->id, 'name', 'Ana María'));

        $this->assertSame('Ana María', $this->ana->fresh()->name);
    }

    /** El índice llega del cliente: que la vista no ofrezca editarla no basta. */
    #[DataProvider('columnasQueNoSeEditan')]
    public function test_una_columna_que_no_se_puede_editar_es_un_403(string $index): void
    {
        $this->expectException(AuthorizationException::class);

        (new TablaEditable)->updateCell($this->ana->id, $index, 'otro');
    }

    /** @return array<string, array{string}> */
    public static function columnasQueNoSeEditan(): array
    {
        return [
            'declarada sin editable()' => ['email'],
            'que no está declarada' => ['role_id'],
            // Si el usuario no puede verla, tampoco cambiarla.
            'escondida con hiddenIf()' => ['notas'],
        ];
    }

    /**
     * `editableIf()` decide por fila (LDT-102), y el servidor lo comprueba: la
     * vista la pinta de sólo lectura, pero el método se alcanza desde el
     * payload.
     */
    public function test_una_fila_que_no_deja_editar_la_columna_es_un_403(): void
    {
        $beto = User::create(['name' => 'Beto', 'sku' => 'visible', 'status' => 'baja']);

        $this->assertTrue((new TablaConFilasFijas)->updateCell($this->ana->id, 'name', 'Ana María'));

        try {
            (new TablaConFilasFijas)->updateCell($beto->id, 'name', 'Otro');
            $this->fail('Se guardó en una fila que no deja editar la columna.');
        } catch (AuthorizationException) {
            $this->assertSame('Beto', $beto->fresh()->name);
        }
    }

    /**
     * Con opciones por fila (LDT-105), el servidor valida contra las de esa
     * fila: lo que vale en una no vale en otra, aunque llegue desde la consola.
     */
    public function test_un_select_con_opciones_por_fila_valida_contra_las_de_esa_fila(): void
    {
        $beto = User::create(['name' => 'Beto', 'sku' => 'visible', 'status' => 'baja']);
        $tabla = new TablaConOpcionesPorFila;

        $this->assertTrue($tabla->updateCell($this->ana->id, 'status', 'activo'));
        $this->assertTrue($tabla->updateCell($beto->id, 'status', 'baja'));
        $this->assertTrue($tabla->updateCell($beto->id, 'status', null));

        $this->expectException(ValidationException::class);
        $tabla->updateCell($this->ana->id, 'status', 'baja');
    }

    /**
     * Una celda combinada guarda en todas las filas que cubre (LDT-107): el
     * nombre de una persona, cambiado en una sola de sus filas, partiría su
     * grupo.
     */
    public function test_una_celda_combinada_guarda_en_todas_sus_filas(): void
    {
        $otra = User::create(['name' => 'Ana', 'sku' => 'visible', 'status' => 'activo']);

        $this->assertTrue((new TablaConGrupo)->updateGroupCell([$this->ana->id, $otra->id], 'name', 'Ana María'));

        $this->assertSame('Ana María', $this->ana->fresh()->name);
        $this->assertSame('Ana María', $otra->fresh()->name);
    }

    /**
     * Todas o ninguna: si una fila no pasa —fuera del alcance, o no deja
     * editar la columna—, ninguna se guarda. Y sólo una columna de grupo
     * escribe en un grupo.
     */
    public function test_si_una_fila_del_grupo_no_pasa_no_se_guarda_ninguna(): void
    {
        $fuera = User::create(['name' => 'Ana', 'sku' => 'oculto', 'status' => 'activo']);
        $deBaja = User::create(['name' => 'Ana', 'sku' => 'visible', 'status' => 'baja']);
        $tabla = new TablaConGrupo;

        try {
            $tabla->updateGroupCell([$this->ana->id, $fuera->id], 'name', 'Otra');
            $this->fail('Se guardó un grupo con una fila fuera del alcance.');
        } catch (ValidationException) {
        }

        try {
            $tabla->updateGroupCell([$this->ana->id, $deBaja->id], 'name', 'Otra');
            $this->fail('Se guardó un grupo con una fila que no deja editar la columna.');
        } catch (AuthorizationException) {
        }

        $this->assertSame('Ana', $this->ana->fresh()->name);

        $this->expectException(AuthorizationException::class);
        $tabla->updateGroupCell([$this->ana->id], 'status', 'baja');
    }

    /**
     * Por defecto, `saveCell()` en cada fila dentro de una transacción: si la
     * segunda falla, la primera vuelve atrás. Y la app puede reescribir
     * `saveGroupCell()` para escribir una sola vez.
     */
    public function test_el_grupo_se_guarda_en_una_transaccion_y_se_puede_reescribir(): void
    {
        $otra = User::create(['name' => 'Ana', 'sku' => 'visible', 'status' => 'activo']);

        $falla = new class extends TablaConGrupo
        {
            protected function saveCell(Model $row, string $index, mixed $value): void
            {
                parent::saveCell($row, $index, $value);

                if ($row->email === null) {
                    throw ValidationException::withMessages(['value' => 'La segunda no se deja.']);
                }
            }
        };
        $this->ana->update(['email' => 'ana@x.test']);

        try {
            $falla->updateGroupCell([$this->ana->id, $otra->id], 'name', 'Ana María');
            $this->fail('Se guardó un grupo cuya segunda fila falló.');
        } catch (ValidationException) {
            $this->assertSame('Ana', $this->ana->fresh()->name);
        }

        $unaVez = new class extends TablaConGrupo
        {
            /** @var list<int> */
            public array $llamadas = [];

            protected function saveGroupCell(Collection $rows, string $index, mixed $value): void
            {
                $this->llamadas[] = $rows->count();
            }
        };

        $unaVez->updateGroupCell([$this->ana->id, $otra->id], 'name', 'Ana María');

        $this->assertSame([2], $unaVez->llamadas);
    }

    public function test_sin_el_permiso_que_pide_la_columna_es_un_403(): void
    {
        $this->expectException(AuthorizationException::class);

        (new TablaEditable)->updateCell($this->ana->id, 'price', '10');
    }

    public function test_con_el_permiso_que_pide_la_columna_guarda(): void
    {
        Gate::define('editar precios', fn (?object $usuario = null): bool => true);

        (new TablaEditable)->updateCell($this->ana->id, 'price', '10.50');

        $this->assertEquals(10.5, $this->ana->fresh()->price);
    }

    /**
     * Un valor que no vale no se guarda, y el error sale bajo la clave de la
     * celda —`cells.{fila}.{índice}`—, que es donde la vista lo busca.
     */
    #[DataProvider('valoresQueNoValen')]
    public function test_un_valor_invalido_no_se_guarda_y_dice_por_que(string $index, mixed $valor): void
    {
        Gate::define('editar precios', fn (?object $usuario = null): bool => true);

        try {
            (new TablaEditable)->updateCell($this->ana->id, $index, $valor);
            $this->fail('Se guardó un valor que no vale.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey("cells.{$this->ana->id}.{$index}", $e->errors());
        }

        $fila = $this->ana->fresh();
        $this->assertSame(['Ana', 'activo', null], [$fila->name, $fila->status, $fila->price]);
    }

    /** @return array<string, array{string, mixed}> */
    public static function valoresQueNoValen(): array
    {
        return [
            'la regla declarada: required' => ['name', ''],
            'la regla declarada: max' => ['name', str_repeat('a', 21)],
            // Las dos de abajo no las declaró nadie: las pone el tipo.
            'number con texto' => ['price', 'abc'],
            'select fuera de sus opciones' => ['status', 'borrado'],
        ];
    }

    /**
     * Una fila fuera de `baseQuery()` no se edita aunque exista, y el aviso es
     * el mismo que el de una fila borrada: distinguirlos confirmaría que existe.
     */
    #[DataProvider('filasQueYaNoEstan')]
    public function test_una_fila_que_no_esta_en_la_tabla_no_se_edita(string $caso): void
    {
        $fila = User::create(['name' => 'Beto', 'sku' => 'oculta']);
        $clave = $caso === 'fuera del alcance' ? $fila->id : 999;

        try {
            (new TablaEditable)->updateCell($clave, 'name', 'Otro');
            $this->fail('Se editó una fila que la tabla no enseña.');
        } catch (ValidationException $e) {
            $this->assertSame(
                [__('zygma-tables::table.cell_row_gone')],
                $e->errors()["cells.{$clave}.name"],
            );
        }

        $this->assertSame('Beto', $fila->fresh()->name);
    }

    /** @return array<string, array{string}> */
    public static function filasQueYaNoEstan(): array
    {
        return ['fuera del alcance' => ['fuera del alcance'], 'borrada' => ['borrada']];
    }

    /**
     * La clave llega del cliente. Si formara la ruta del validador, `1.price`
     * apuntaría a un sitio sin valor y `numeric` no se aplicaría. Aquí la fila
     * no aparece —SQLite no lee `'1.price'` como `1`, MySQL sí—, así que lo
     * que se exige es que el error sea el de la regla y no el de la fila.
     */
    public function test_una_clave_con_punto_no_se_salta_las_reglas(): void
    {
        Gate::define('editar precios', fn (?object $usuario = null): bool => true);

        try {
            (new TablaEditable)->updateCell("{$this->ana->id}.price", 'price', 'abc');
            $this->fail('Una clave con punto se saltó la validación.');
        } catch (ValidationException $e) {
            $this->assertNotSame(
                [__('zygma-tables::table.cell_row_gone')],
                $e->errors()["cells.{$this->ana->id}.price.price"],
            );
        }
    }

    /**
     * Un `saveCell()` reescrito rechaza con la clave que quiera, y el error
     * llega igual a la celda: si no, se quedaría abierta sin decir por qué.
     */
    public function test_el_rechazo_de_un_savecell_propio_llega_a_la_celda(): void
    {
        $tabla = new class extends TablaEditable
        {
            protected function saveCell(Model $row, string $index, mixed $value): void
            {
                throw ValidationException::withMessages(['lote' => 'No cuadra con el lote.']);
            }
        };

        try {
            $tabla->updateCell($this->ana->id, 'name', 'Ana María');
            $this->fail('El rechazo de saveCell() no llegó.');
        } catch (ValidationException $e) {
            $this->assertSame(['cells.'.$this->ana->id.'.name' => ['No cuadra con el lote.']], $e->errors());
        }
    }

    /**
     * Un catálogo que sale de la base puede estar vacío, y eso es un dato y no
     * un error al declarar: la tabla se pinta, y el select no acepta nada
     * (LDT-75).
     */
    public function test_un_select_con_el_catalogo_vacio_se_declara_y_no_acepta_nada(): void
    {
        $columna = Column::make('Banco', 'status')->editable('select', options: []);

        $this->assertSame([], $columna->toHeader()['options']);
        $this->assertTrue(Validator::make(['value' => 'activo'], ['value' => $columna->editRules()])->fails());
    }

    /** `update()` la descartaría en silencio y la celda diría «guardado». */
    public function test_una_columna_editable_fuera_de_fillable_revienta(): void
    {
        $tabla = new TablaEditable;
        $tabla->modelo = new class extends User
        {
            protected $table = 'users';

            protected $fillable = ['email'];

            protected $guarded = ['*'];
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('$fillable');

        $tabla->updateCell($this->ana->id, 'name', 'Ana María');
    }

    /**
     * La cabecera dice qué editor pintar, y sin el permiso no pinta ninguno:
     * abrir uno que el servidor va a rechazar con un 403 sería prometer de más
     * (LDT-70).
     */
    public function test_la_cabecera_ofrece_el_editor_solo_a_quien_puede_usarlo(): void
    {
        $precio = Column::make('Precio', 'price')->editable('number', can: 'editar precios');

        $this->assertNull(Column::make('Correo', 'email')->toHeader()['editable']);
        $this->assertSame('text', Column::make('Nombre', 'name')->editable()->toHeader()['editable']);
        $this->assertNull($precio->toHeader()['editable']);

        Gate::define('editar precios', fn (?object $usuario = null): bool => true);

        $this->assertSame('number', $precio->toHeader()['editable']);
    }

    /** Lo que no tiene dónde guardarse revienta al declararlo, no al editar. */
    #[DataProvider('declaracionesImposibles')]
    public function test_lo_que_no_se_puede_editar_revienta_al_declararlo(callable $declarar, string $motivo): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($motivo);

        $declarar();
    }

    /** @return array<string, array{callable, string}> */
    public static function declaracionesImposibles(): array
    {
        return [
            'una relación' => [fn () => Column::make('Rol', 'rol.name')->editable(), 'relación'],
            'la de acciones' => [fn () => Column::action()->editable(), 'acciones'],
            'un tipo que no existe' => [fn () => Column::make('Nombre', 'name')->editable('email'), 'no existe'],
            'un select sin opciones' => [fn () => Column::make('Estado', 'status')->editable('select'), 'necesita sus opciones'],
            'un agregado' => [fn () => Column::make('Roles', 'roles')->counts()->editable(), 'agregado'],
            'un agregado declarado después' => [fn () => Column::make('Roles', 'roles')->editable()->counts(), 'agregado'],
            'reemplazar lo que no se escribe' => [fn () => Column::make('Activo', 'status')->editable('checkbox', replace: true), 'reemplazar'],
        ];
    }

    /**
     * Una clave —una CLABE, un celular— sólo viaja completa cuando el usuario
     * la pide. Con `replace`, la celda pinta su máscara y el valor no está en
     * el HTML: ni en el `x-data` ni hasheado en el `wire:key`, que con los
     * últimos dígitos a la vista bastaría para recuperarlo (LDT-70).
     */
    public function test_lo_que_se_reemplaza_no_viaja_al_navegador(): void
    {
        $html = Blade::render(
            "<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\">\n@cell('email', \$row)\n<span>•••• .test</span>\n@endcell\n</x-zygma-table>",
            [
                'headers' => [Column::make('Correo', 'email')->editable('text', replace: true)->toHeader()],
                'rows' => collect([$this->ana]),
            ],
        );

        $this->assertStringContainsString('•••• .test', $html);
        $this->assertStringContainsString('data-editable', $html);
        $this->assertStringNotContainsString('ana@x.test', $html);
        $this->assertStringNotContainsString((string) crc32('ana@x.test'), $html);
    }
}
