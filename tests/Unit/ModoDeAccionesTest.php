<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

/**
 * El modo de la columna de acciones sale de cuántas VE el usuario, no de
 * cuántas pintó el componente.
 *
 * El corte que el paquete documenta —hasta tres se abarcan de un vistazo,
 * cuatro y cinco se leen una por una, seis o más se buscan— sólo dice la
 * verdad si la cuenta incluye lo que la celda pone al lado. Sin eso el fallo
 * es mudo: la tabla se ve «bien» y sólo se nota contando los glifos a ojo.
 */
class ModoDeAccionesTest extends TestCase
{
    /** Pinta la columna con `$slot` acciones propias y `$extra` declaradas al lado. */
    private function modo(int $propias, int $extra = 0): string
    {
        $slot = str_repeat('<span data-accion-de-fila></span>', $propias);

        $html = Blade::render(
            '<x-ui.table.actions :row="$row" :extra="$extra">'.$slot.'</x-ui.table.actions>',
            ['row' => (object) ['id' => 1], 'extra' => $extra],
        );

        preg_match('/data-acciones="([a-z]+)"/', $html, $casa);

        return $casa[1] ?? 'sin modo';
    }

    public function test_hasta_tres_se_pintan_sueltas(): void
    {
        $this->assertSame('inline', $this->modo(1));
        $this->assertSame('inline', $this->modo(3));
    }

    public function test_de_cuatro_a_cinco_se_recogen_en_menu(): void
    {
        $this->assertSame('menu', $this->modo(4));
        $this->assertSame('menu', $this->modo(5));
    }

    public function test_de_seis_en_adelante_se_reparten_en_cuadricula(): void
    {
        $this->assertSame('grid', $this->modo(6));
    }

    /**
     * El caso que motivó la prop: tres acciones propias y un interruptor al
     * lado son cuatro glifos en pantalla, y cuatro se recogen.
     */
    public function test_lo_que_se_pinta_al_lado_entra_en_la_cuenta(): void
    {
        $this->assertSame('inline', $this->modo(3), 'sin declararlo, tres son tres');
        $this->assertSame('menu', $this->modo(3, extra: 1), 'con el interruptor al lado son cuatro');
    }

    /**
     * Y sigue adaptándose por fila: quitar una acción devuelve el modo suelto
     * sin que nadie toque la vista. Forzar el modo a mano congelaba esto.
     */
    public function test_la_decision_sigue_siendo_por_fila(): void
    {
        $this->assertSame('menu', $this->modo(3, extra: 1));
        $this->assertSame('inline', $this->modo(2, extra: 1));
    }

    /** Un número negativo no puede restar acciones que sí se ven. */
    public function test_un_extra_negativo_no_resta(): void
    {
        $this->assertSame('menu', $this->modo(4, extra: -2));
    }
}
