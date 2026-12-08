<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;

/**
 * Pulsar la fila llama al método que la tabla declara, con su clave (LDT-57).
 */
class ClicEnLaFilaTest extends TestCase
{
    private function render(string $atributos): string
    {
        return Blade::render(
            "<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\"{$atributos} />",
            [
                'headers' => [Column::make('Nombre', 'name')->toHeader()],
                'rows' => collect([new FilaDeUuid(['id' => '01a0ec0d-73bf-7181-8c7e-8c9bc3f3b30b', 'name' => 'Pedrito'])]),
            ],
        );
    }

    /** La clave va por `Js::from()`: un UUID a pelo sería un SyntaxError en el navegador (LDT-6). */
    public function test_con_row_click_la_fila_llama_al_metodo_con_su_clave(): void
    {
        $html = $this->render(' row-click="verRapido"');

        $this->assertStringContainsString("\$wire.call('verRapido', '01a0ec0d-73bf-7181-8c7e-8c9bc3f3b30b')", $html);
        $this->assertMatchesRegularExpression('/<tr[^>]*class="[^"]*zygma-table-fila-clicable cursor-pointer/s', $html);
    }

    /**
     * En modo ficha, tocarla solo la despliega: ni chevrón ni pie, y el
     * row-click queda para la tabla, que es la única con `display: table-row`.
     */
    public function test_en_modo_ficha_la_fila_solo_se_despliega(): void
    {
        $html = $this->render(' row-click="verRapido" mobile="cards"');

        $this->assertStringContainsString("if (getComputedStyle(\$el).display !== 'table-row') { abierta = ! abierta; return; }", $html);
        $this->assertStringNotContainsString('zygma-table-desplegar', $html);
        $this->assertStringNotContainsString('zygma-table-ver-mas', $html);
    }

    public function test_sin_row_click_la_fila_no_llama_a_nada(): void
    {
        $html = $this->render('');

        $this->assertStringNotContainsString('$wire.call(', $html);
        $this->assertDoesNotMatchRegularExpression('/<tr[^>]*class="[^"]*cursor-pointer/s', $html);
    }
}

class FilaDeUuid extends Model
{
    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;
}
