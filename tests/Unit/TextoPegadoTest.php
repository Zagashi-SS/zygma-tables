<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Validation\ValidationException;

/**
 * Lo que se pega en una celda se lee como si se hubiera tecleado (LDT-113,
 * LDT-118): un select busca la opción por su rótulo, la casilla entiende Sí y
 * No, y una columna de dígitos se queda con los dígitos.
 */
class TextoPegadoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->setLocale('es');
    }

    public function test_un_select_busca_la_opcion_por_su_rotulo_sin_acentos_ni_mayusculas(): void
    {
        $columna = Column::make('Parentesco', 'relationship')->editable('select', options: ['mama' => 'Mamá', 'papa' => 'Papá']);

        $this->assertSame('mama', $columna->pastedValue('  MAMA '));
        $this->assertNull($columna->pastedValue(' '));
    }

    public function test_la_primera_opcion_de_una_lista_tambien_se_encuentra(): void
    {
        $columna = Column::make('Producto', 'product')->editable('select', options: ['Débito', 'Crédito']);

        $this->assertSame('0', $columna->pastedValue('débito'));
    }

    public function test_las_opciones_de_la_fila_se_leen_con_la_fila(): void
    {
        $columna = Column::make('Estado', 'status')->editable('select', options: fn (User $usuario): array => $usuario->name === 'Ana'
            ? ['activo' => 'Activo']
            : ['baja' => 'De baja']);

        $this->assertSame('activo', $columna->pastedValue('Activo', new User(['name' => 'Ana'])));
        $this->assertSame('baja', $columna->pastedValue('De baja', new User(['name' => 'Beto'])));
    }

    public function test_un_rotulo_que_no_esta_dice_cual_y_de_que_columna(): void
    {
        $columna = Column::make('Parentesco', 'relationship')->editable('select', options: ['mama' => 'Mamá']);

        $this->assertSame('“Tía” no está entre las opciones de Parentesco.', $this->motivo(fn () => $columna->pastedValue(' Tía ')));
    }

    public function test_la_casilla_entiende_si_y_no(): void
    {
        $columna = Column::make('Desechable', 'is_disposable')->editable('checkbox');

        $this->assertTrue($columna->pastedValue('Sí'));
        $this->assertTrue($columna->pastedValue('si'));
        $this->assertFalse($columna->pastedValue('NO'));
        $this->assertFalse($columna->pastedValue(''));
        $this->assertSame('“Quizá” no es Sí ni No.', $this->motivo(fn () => $columna->pastedValue('Quizá')));
    }

    public function test_una_columna_de_digitos_se_queda_con_los_digitos(): void
    {
        $columna = Column::make('CLABE', 'clabe')->editable('text', 'nullable|digits:18', replace: true);

        $this->assertSame('012180001234567897', $columna->pastedValue('012 180 0012 3456 7897'));
    }

    public function test_lo_demas_llega_tal_cual(): void
    {
        $this->assertSame(' Ana López ', Column::make('Nombre', 'name')->editable()->pastedValue(' Ana López '));
        $this->assertSame('1990-03-15', Column::make('Cumpleaños', 'birthday')->editable('date')->pastedValue('1990-03-15'));
    }

    private function motivo(callable $pegar): string
    {
        try {
            $pegar();
        } catch (ValidationException $e) {
            return $e->validator->errors()->first('value');
        }

        $this->fail('Se esperaba que el valor no se aceptara.');
    }
}
