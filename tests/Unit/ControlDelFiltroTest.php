<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Filter;
use Zygma\Tables\Tests\TestCase;

/**
 * Un filtro puede describir su control, y eso no es tener uno (LDT-40).
 *
 * La diferencia importa: `->select($opciones)` es un dato que la vista puede
 * usar o ignorar, no una subclase con su propia plantilla. Sigue habiendo un
 * solo tipo de filtro — que es lo que LDT-1 decidió al no copiar los doce de
 * rappasoft.
 */
class ControlDelFiltroTest extends TestCase
{
    public function test_un_filtro_sin_control_no_describe_ninguno(): void
    {
        $filtro = Filter::make('Estado', 'estado');

        $this->assertNull($filtro->control());
        $this->assertSame([], $filtro->options());
    }

    public function test_un_select_declara_sus_opciones_y_su_placeholder(): void
    {
        $filtro = Filter::make('Categoría', 'category')
            ->select(['1' => 'Papelería', '2' => 'Limpieza'], 'Todas las categorías');

        $this->assertSame('select', $filtro->control());
        $this->assertSame(['1' => 'Papelería', '2' => 'Limpieza'], $filtro->options());
        $this->assertSame('Todas las categorías', $filtro->placeholder());
    }

    /**
     * Y las opciones entran perezosas: el closure no corre al declarar.
     *
     * Es el punto entero del contrato. `filters()` se llama en cada render, así
     * que un array ya resuelto significa consultar la base también en las
     * tablas que nunca abren el panel de filtros.
     */
    public function test_las_opciones_no_se_resuelven_al_declarar(): void
    {
        $veces = 0;

        $filtro = Filter::make('Categoría', 'category')
            ->select(function () use (&$veces): array {
                $veces++;

                return ['1' => 'Papelería'];
            });

        $this->assertSame(0, $veces, 'El closure corrió al declarar el filtro.');

        $filtro->options();

        $this->assertSame(1, $veces);
    }

    /** Y se resuelven una sola vez, aunque la vista pregunte dos. */
    public function test_las_opciones_se_resuelven_una_sola_vez(): void
    {
        $veces = 0;

        $filtro = Filter::make('Rol', 'role')->select(function () use (&$veces): array {
            $veces++;

            return ['admin' => 'Administrador'];
        });

        $filtro->options();
        $filtro->options();

        $this->assertSame(1, $veces);
    }

    /** El interruptor no lleva opciones: su único estado es estar puesto. */
    public function test_un_interruptor_no_declara_opciones(): void
    {
        $filtro = Filter::make('Sólo agotados', 'sin_stock')->toggle();

        $this->assertSame('toggle', $filtro->control());
        $this->assertSame([], $filtro->options());
    }
}
