<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Tests\Fixtures\User;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\ViewException;

/** Un estado como el que casteara un modelo de la app (LDT-109). */
enum EstadoDePrueba: string
{
    case Activo = 'activo';
    case Baja = 'baja';
}

/**
 * Lo que pinta cada tipo de celda editable antes de que nadie la toque (LDT-72).
 *
 * Que el select se abra, la casilla cambie y la fecha confirme se prueba en el
 * humo del sandbox, en un navegador de verdad.
 */
class EditoresDeCeldaTest extends TestCase
{
    /** @param  array<int, Column>  $columns */
    private function render(array $columns, int $filas = 1): string
    {
        $rows = collect(range(1, $filas))->map(function (int $id): User {
            $fila = new User(['name' => "Ana {$id}", 'status' => 'activo', 'activo' => true]);
            $fila->id = $id;
            $fila->created_at = Carbon::parse('2026-10-27 15:30:00');

            return $fila;
        });

        return Blade::render('<x-zygma-table :headers="$headers" :rows="$rows" />', [
            'headers' => array_map(fn (Column $column): array => $column->toHeader(), $columns),
            'rows' => $rows,
        ]);
    }

    /**
     * El select enseña el rótulo y no la clave, y sus opciones viajan una vez
     * por tabla: con un catálogo largo, una copia por fila pesaba más que la
     * tabla entera.
     */
    public function test_el_select_ensena_el_rotulo_y_sus_opciones_viajan_una_vez(): void
    {
        $html = $this->render([
            Column::make('Estado', 'status')->editable('select', options: ['activo' => 'Al corriente', 'baja' => 'De baja']),
        ], filas: 3);

        // Una vez en cada celda y una en las opciones de la tabla.
        $this->assertSame(4, substr_count($html, 'Al corriente'));
        // La que ninguna fila tiene, sólo en las opciones.
        $this->assertSame(1, substr_count($html, 'De baja'));
    }

    /**
     * Hasta dónde deja escribir el editor sale de las reglas (LDT-88): el
     * largo de `digits`, `digits_between` o el `max` de un texto —el de un
     * número es su valor—, la menor si hay varias, y el teclado numérico.
     */
    public function test_los_limites_del_editor_salen_de_las_reglas(): void
    {
        $limites = fn (string $tipo, string|array $reglas): array => Column::make('X', 'x')->editable($tipo, $reglas)->editLimits();

        $this->assertSame(['maxlength' => 18, 'inputmode' => 'numeric', 'digits' => true], $limites('text', 'nullable|digits:18'));
        $this->assertSame(['maxlength' => 12, 'inputmode' => 'numeric', 'digits' => true], $limites('text', 'digits_between:10,12'));
        $this->assertSame(['maxlength' => 120, 'inputmode' => null, 'digits' => false], $limites('text', ['required', 'max:255', 'max:120']));
        $this->assertSame(['maxlength' => null, 'inputmode' => 'decimal', 'digits' => false], $limites('number', 'max:100'));
        $this->assertSame(['maxlength' => null, 'inputmode' => 'numeric', 'digits' => false], $limites('text', 'integer'));
        $this->assertSame(['maxlength' => null, 'inputmode' => null, 'digits' => false], $limites('text', []));
    }

    /** El editor los lleva; el que reemplaza también, y eso se prueba en el humo de la captura. */
    public function test_el_editor_lleva_los_limites_y_el_filtro_de_digitos(): void
    {
        $html = $this->render([
            Column::make('Clave', 'name')->editable('text', 'nullable|digits:18'),
            Column::make('Estado', 'status')->editable('text', 'max:40'),
        ]);

        $this->assertMatchesRegularExpression('/inputmode="numeric"\s+maxlength="18"/', $html);
        $this->assertStringContainsString('maxlength="40"', $html);
        // Las dos avisan lo que no entra (LDT-89), cada una con su motivo.
        $this->assertSame(2, substr_count($html, 'x-on:paste="alPegar($event)"'));
        $this->assertSame(2, substr_count($html, 'role="status"'));
        $this->assertStringContainsString(__('zygma-tables::table.editor.max_digits', ['n' => 18]), $html);
        $this->assertStringContainsString(__('zygma-tables::table.editor.max_chars', ['n' => 40]), $html);
    }

    /**
     * La fecha llega al editor en ISO y sin hora, que es lo que entiende el
     * campo nativo, y a la vista con el formato del idioma (LDT-99).
     */
    public function test_la_fecha_se_pinta_sin_hora_y_con_el_formato_del_idioma(): void
    {
        app()->setLocale('es');
        $html = $this->render([Column::make('Alta', 'created_at')->editable('date')]);

        $this->assertSame('2026-10-27', $this->datosDeCeldas($html)[0]['valor']);
        $this->assertStringContainsString('27/10/2026', $html);
        $this->assertStringNotContainsString('15:30', $html);
        $this->assertStringContainsString('type="date"', $html);
    }

    /**
     * Una fila que no deja editar la columna la pinta de sólo lectura (LDT-102),
     * y se lee como la editable: el rótulo del select, la fecha en el formato
     * del idioma, la casilla marcada. Sin compartir eso, una misma columna
     * enseñaba el rótulo en unas filas y la clave cruda en otras.
     */
    public function test_la_fila_que_no_deja_editar_se_pinta_de_solo_lectura_y_se_lee_igual(): void
    {
        app()->setLocale('es');
        $html = $this->render([
            Column::make('Estado', 'status')->editable('select', options: ['activo' => 'Al corriente'])
                ->editableIf(fn (User $fila): bool => $fila->id === 1),
            Column::make('Alta', 'created_at')->editable('date')->editableIf(fn (): bool => false),
            Column::make('Activo', 'activo')->editable('checkbox')->editableIf(fn (): bool => false),
        ], filas: 2);

        // Sólo el Estado de la fila 1 es una celda editable.
        $this->assertSame(1, substr_count($html, 'wire:key="celda-'));
        // El rótulo en las dos filas, y una vez más en las opciones de la tabla.
        $this->assertSame(3, substr_count($html, 'Al corriente'));
        $this->assertSame(2, substr_count($html, '27/10/2026'));
        $this->assertStringNotContainsString('15:30', $html);
        $this->assertSame(2, substr_count($html, '<input type="checkbox" disabled checked'));
    }

    /**
     * Con opciones por fila (LDT-105), cada celda lleva las suyas y el rótulo
     * sale de ellas, también en la de sólo lectura. No viajan en la tabla: no
     * son de la columna.
     */
    public function test_las_opciones_por_fila_viajan_en_su_celda_y_dan_su_rotulo(): void
    {
        $html = $this->render([
            Column::make('Estado', 'status')
                ->editable('select', options: fn (User $fila): array => ['activo' => $fila->id === 1 ? 'Al corriente' : 'Vigente'])
                ->editableIf(fn (User $fila): bool => $fila->id === 1),
        ], filas: 2);

        // La fila 1, editable: en lo que se ve y en sus opciones.
        $this->assertSame(2, substr_count($html, 'Al corriente'));
        $this->assertSame([['value' => 'activo', 'label' => 'Al corriente']], $this->datosDeCeldas($html)[0]['opcionesDeFila']);
        // La fila 2, de sólo lectura: sólo en lo que se ve.
        $this->assertSame(1, substr_count($html, 'Vigente'));
    }

    /**
     * Un atributo casteado a un enum respaldado revienta si se convierte a
     * texto (LDT-109): la celda usa su valor, que es la clave de sus
     * opciones, y lo mismo el export.
     */
    public function test_un_valor_casteado_a_enum_se_lee_y_se_exporta_por_su_valor(): void
    {
        $fila = new User(['name' => 'Ana']);
        $fila->id = 1;
        $fila->status = EstadoDePrueba::Activo;
        $columna = Column::make('Estado', 'status')->editable('select', options: ['activo' => 'Al corriente', 'baja' => 'De baja']);

        $html = Blade::render('<x-zygma-table :headers="$headers" :rows="$rows" />', [
            'headers' => [$columna->toHeader()],
            'rows' => collect([$fila]),
        ]);

        $this->assertSame('activo', $this->datosDeCeldas($html)[0]['valor']);
        // En la celda y en las opciones de la tabla.
        $this->assertSame(2, substr_count($html, 'Al corriente'));
        $this->assertSame('activo', $columna->exportValue($fila));
    }

    /**
     * Un texto de varias líneas enseña sólo la primera, cortada, y su editor
     * lleva el contexto de la fila (LDT-111). Con un editor propio, la celda
     * escucha el «Guardar» del panel grande y avisa de lo que no entra.
     */
    public function test_un_texto_largo_ensena_su_primera_linea_y_lleva_su_contexto(): void
    {
        $rows = collect([1, 2])->map(function (int $id): User {
            $fila = new User(['name' => "Ana {$id}", 'notas' => "Primera línea {$id}\nSegunda línea {$id}"]);
            $fila->id = $id;

            return $fila;
        });
        $notas = Column::make('Notas', 'notas')->editable('text', 'max:2000')->multiline()
            ->editorContext(fn (User $fila): string => "Notas de {$fila->name}")
            ->editableIf(fn (User $fila): bool => $fila->id === 1);

        $html = Blade::render("<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\">\n@editor('notas')\n<textarea x-model=\"borrador\"></textarea>\n@endeditor\n</x-zygma-table>", [
            'headers' => [$notas->toHeader()],
            'rows' => $rows,
        ]);

        // La editable, con la primera línea cortada en su caja.
        $this->assertMatchesRegularExpression('/class="truncate">\s*Primera línea 1\s*<\/div>/', $html);
        $this->assertSame('Notas de Ana 1', $this->datosDeCeldas($html)[0]['contexto']);
        $this->assertStringContainsString('x-on:zygma-cell-save="confirmar()"', $html);
        $this->assertStringContainsString('x-on:keydown.window="if (dentro($event.target)) alTeclear($event)"', $html);
        // La de sólo lectura, cortada en su celda y sin la segunda línea.
        $this->assertStringContainsString('Primera línea 2', $html);
        $this->assertStringNotContainsString('Segunda línea 2', $html);
    }

    /** @param  array<int, Column>  $columns */
    /**
     * La lógica de la celda no viaja en cada una (LDT-131): eran 16 KB por
     * celda, el 74 % del HTML de la captura, repetidos en cada render. Cada
     * celda lleva sólo sus datos, y la lógica llega una vez por página.
     */
    public function test_la_logica_de_la_celda_no_viaja_en_cada_una(): void
    {
        $html = $this->render([Column::make('Nombre', 'name')->editable(), Column::make('Correo', 'email')->editable()], filas: 2);

        $this->assertCount(4, $this->datosDeCeldas($html));
        $this->assertStringNotContainsString('confirmar(destino', $html);
    }

    /**
     * La lógica llega sin escapes que Livewire se coma (LDT-131): en la primera
     * carga mete los assets en el `<head>` con un `preg_replace`, que lee una
     * barra invertida o un `$` con dígito como parte del reemplazo. El selector
     * del componente llegaba sin escapar y cada guardado reventaba.
     */
    public function test_la_logica_de_la_celda_sobrevive_a_la_inyeccion_de_livewire(): void
    {
        $logica = app('zygma-tables.celda');

        $this->assertStringContainsString('zygmaTableCelda', $logica);
        $this->assertStringNotContainsString('\\', $logica);
        $this->assertDoesNotMatchRegularExpression('/\$\{?\d/', $logica);
    }

    /**
     * Los datos con que arranca cada celda editable, en orden (LDT-131): lo que
     * va en su `x-data="zygmaTableCelda(...)"`, que `@js` escribe como
     * `JSON.parse('…')` con las comillas escapadas.
     *
     * @return list<array<string, mixed>>
     */
    private function datosDeCeldas(string $html): array
    {
        preg_match_all("/zygmaTableCelda\\(JSON\\.parse\\('(.*?)'\\)\\)/", $html, $coincidencias);

        return array_map(fn (string $texto): array => json_decode((string) json_decode('"'.$texto.'"'), true), $coincidencias[1]);
    }

    private function renderConEditor(array $columns, string $editor): string
    {
        $rows = collect(range(1, 3))->map(function (int $id): User {
            $fila = new User(['name' => "Ana {$id}", 'status' => 'activo']);
            $fila->id = $id;

            return $fila;
        });

        return Blade::render("<x-zygma-table :headers=\"\$headers\" :rows=\"\$rows\">\n{$editor}\n</x-zygma-table>", [
            'headers' => array_map(fn (Column $column): array => $column->toHeader(), $columns),
            'rows' => $rows,
            'catalogo' => 'catálogo-de-la-vista',
        ]);
    }

    /**
     * El editor de la vista se pinta una vez por tabla, en un molde, y no por
     * fila: con un catálogo largo, una copia por fila pesaba más que la tabla
     * entera (LDT-78).
     */
    public function test_el_editor_propio_se_pinta_una_vez_y_cada_celda_lo_copia(): void
    {
        $html = $this->renderConEditor(
            [Column::make('Estado', 'status')->editable('select', options: ['activo' => 'Activo', 'baja' => 'De baja'])],
            "@editor('status')\n<div class=\"mi-desplegable\" x-modelable=\"x\" x-model=\"borrador\">{{ \$catalogo }}</div>\n@endeditor",
        );

        // Ve las variables de la vista: de ahí sale el catálogo de un desplegable.
        $this->assertStringContainsString('catálogo-de-la-vista', $html);

        $this->assertSame(1, substr_count($html, 'mi-desplegable'));
        $this->assertMatchesRegularExpression('/<template data-editor-de="status">\s*<div class="mi-desplegable"/', $html);
        $this->assertSame(3, substr_count($html, '<div data-editor-propio'));
        // Lo que el editor no entiende sale como aviso de la celda (LDT-132).
        $this->assertStringContainsString('x-on:zygma-cell-invalid="aviso = $event.detail.message"', $html);
        // Ni el select del motor: el editor es el de la vista.
        $this->assertStringNotContainsString('x-ref="entrada"', $html);
    }

    /**
     * Para un selector predictivo (LDT-93): la columna que se abre al llegar
     * lo dice en cada celda, su editor propio oye el Enter del selector, y
     * la tecla que abrió la celda viaja en `tecleado`.
     */
    public function test_el_selector_predictivo_se_abre_al_llegar_y_su_enter_guarda(): void
    {
        $html = $this->renderConEditor(
            [Column::make('Estado', 'status')->editable('select', options: ['activo' => 'Activo'])->openOnArrival()],
            "@editor('status')\n<div class=\"mi-combobox\" x-modelable=\"x\" x-model=\"borrador\"></div>\n@endeditor",
        );

        $this->assertSame(3, substr_count($html, 'data-abre-al-llegar x-on:zygma-table-abrir="abrir(null, true)"'));
        $this->assertSame(3, substr_count($html, 'x-on:zygma-cell-enter="alPulsarEnter($event)"'));
        $this->assertStringNotContainsString('zygma-combobox-enter="', $html);
        $this->assertTrue($this->datosDeCeldas($html)[0]['guardaTecleado']);
        $this->assertStringContainsString('x-on:pointerdown="apuntarClic($event)"', $html);

        $sinAbrir = $this->renderConEditor([Column::make('Estado', 'status')->editable()], '');
        $this->assertStringNotContainsString('data-abre-al-llegar x-on:zygma-table-abrir', $sinAbrir);
    }

    /** Una errata en el índice revienta, como un `@cell` sin columna. */
    public function test_un_editor_sin_columna_revienta(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('El bloque @editor «estatus»');

        $this->renderConEditor([Column::make('Estado', 'status')->editable()], "@editor('estatus')\n<input>\n@endeditor");
    }

    /** Sin el permiso de editar, el bloque sobra y no se pinta. */
    public function test_sin_el_permiso_el_editor_propio_no_se_pinta(): void
    {
        Gate::define('editar estados', fn (?object $usuario = null): bool => false);

        $html = $this->renderConEditor(
            [Column::make('Estado', 'status')->editable(can: 'editar estados')],
            "@editor('status')\n<div class=\"mi-desplegable\"></div>\n@endeditor",
        );

        $this->assertStringNotContainsString('mi-desplegable', $html);
    }

    /**
     * La casilla es su propio control: sin modo de edición, y fuera del
     * recorrido de Tab. Enlaza `borrador`, que es por donde guarda, y se ve
     * como la de selección (LDT-98).
     */
    public function test_la_casilla_se_pinta_como_casilla_sin_editor(): void
    {
        $html = $this->render([Column::make('Activo', 'activo')->editable('checkbox')]);

        $this->assertMatchesRegularExpression('/<input type="checkbox" tabindex="-1"[^>]*x-model="borrador"[^>]*class="form-checkbox /', $html);
        $this->assertStringNotContainsString('x-if="editando"', $html);
    }

    /**
     * Con `@editor`, la casilla de la vista sustituye a la nativa y está
     * siempre a la vista: copia su molde al montarse, sin `x-if` (LDT-98).
     * Fuera del morph, o cada repintado de la tabla la vaciaba.
     */
    public function test_la_casilla_con_editor_copia_su_molde_al_montarse(): void
    {
        $html = $this->renderConEditor(
            [Column::make('Activo', 'status')->editable('checkbox')],
            "@editor('status')\n<input type=\"checkbox\" class=\"mi-casilla\" x-model=\"borrador\">\n@endeditor",
        );

        $this->assertSame(3, substr_count($html, 'wire:ignore x-init="copiarMolde($el)"'));
        $this->assertSame(1, substr_count($html, 'mi-casilla'));
        $this->assertDoesNotMatchRegularExpression('/<input type="checkbox" tabindex="-1"/', $html);
        $this->assertStringNotContainsString('x-if="editando"', $html);
    }
}
