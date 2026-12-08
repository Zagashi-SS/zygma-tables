<?php

namespace Zygma\Tables\Tests\Unit;

use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;
use Zygma\Tables\Tests\TestCase;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tabla mínima con los tres casos que una chapa tiene que saber leer: un select
 * cuyo valor es un id, un texto suelto y un rango con unidad.
 */
class TablaConChapas
{
    use HasTable;

    public string $filterCategory = '';

    public string $filterBrand = '';

    public array $filterPrice = ['min' => '', 'max' => ''];

    public string $filterBank = '';

    protected function columns(): array
    {
        return [Column::make('Nombre', 'name')];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'name', 'direction' => 'asc'];
    }

    protected function filters(): array
    {
        return [
            Filter::make('Categoría', 'category')
                ->select(['7' => 'Papelería', '9' => 'Limpieza'])
                ->using(fn (Builder $q, string $v) => $q->where('category_id', $v)),

            Filter::make('Marca', 'brand')
                ->select(['Bosch' => 'Bosch'])
                ->using(fn (Builder $q, string $v) => $q->where('brand', $v)),

            Filter::make('Precio', 'price')
                ->range('$', '0.01')
                ->using(fn (Builder $q, array $v) => $q),

            // La lista de zygma-ui: una opción suelta y un grupo (LDT-114).
            Filter::make('Banco', 'bank')
                ->select([
                    ['value' => 'nu', 'label' => 'Nu', 'icon' => 'nu.svg'],
                    ['label' => 'Tradicionales', 'options' => [['value' => 'bbva', 'label' => 'BBVA']]],
                ])
                ->using(fn (Builder $q, string $v) => $q->where('bank', $v)),
        ];
    }
}

/**
 * Las chapas salen del motor y no de la vista (LDT-1, regla de la casa: el
 * componente declara, la vista pinta).
 *
 * Escritas a mano en la plantilla, cada piel repetía un `if` por filtro y cada
 * tabla nueva volvía a empezar; y el día que un filtro cambiaba de etiqueta,
 * la chapa seguía diciendo la vieja.
 */
class ChapasDeFiltroTest extends TestCase
{
    /**
     * El idioma, dicho a propósito: las palabras del rango salen de las
     * traducciones del paquete, y la suite corre en inglés por defecto. Sin
     * fijarlo, este caso comprobaba una cadena en un idioma y el siguiente en
     * otro sin que se notara.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->setLocale('es');
    }

    public function test_sin_filtros_puestos_no_hay_chapas(): void
    {
        $this->assertSame([], (new TablaConChapas)->activeFilterChips());
    }

    /**
     * Un select guarda un id y enseña su nombre. Es la única parte que la vista
     * sabía y el motor no, y la contestan las opciones del propio filtro.
     */
    public function test_un_select_se_lee_por_su_opcion_y_no_por_su_valor(): void
    {
        $tabla = new TablaConChapas;
        $tabla->filterCategory = '7';

        $this->assertSame(
            [['label' => 'Categoría', 'value' => 'Papelería', 'property' => 'filterCategory']],
            $tabla->activeFilterChips()
        );
    }

    /** Y lo que no está en las opciones se enseña tal cual, sin inventar. */
    /**
     * La lista de zygma-ui también se lee por su rótulo, dentro de un grupo o
     * fuera de él (LDT-114). Antes la chapa enseñaba el valor: en la app de origen,
     * un uuid.
     */
    public function test_una_lista_con_grupos_se_lee_por_su_rotulo(): void
    {
        $tabla = new TablaConChapas;

        $tabla->filterBank = 'nu';
        $this->assertSame('Nu', $tabla->activeFilterChips()[0]['value']);

        $tabla->filterBank = 'bbva';
        $this->assertSame('BBVA', $tabla->activeFilterChips()[0]['value']);
    }

    public function test_un_valor_sin_opcion_se_enseña_tal_cual(): void
    {
        $tabla = new TablaConChapas;
        $tabla->filterBrand = 'Makita';

        $this->assertSame('Makita', $tabla->activeFilterChips()[0]['value']);
    }

    /**
     * El rango se dice en palabras cuando le falta un extremo: «desde 100» es
     * una media respuesta legítima, y la más usada.
     */
    public function test_el_rango_se_lee_con_su_unidad_y_por_los_extremos_que_tenga(): void
    {
        $tabla = new TablaConChapas;

        $tabla->filterPrice = ['min' => '10', 'max' => '50'];
        $this->assertSame('10 $ – 50 $', $tabla->activeFilterChips()[0]['value']);

        $tabla->filterPrice = ['min' => '10', 'max' => ''];
        $this->assertSame('desde 10 $', $tabla->activeFilterChips()[0]['value']);

        $tabla->filterPrice = ['min' => '', 'max' => '50'];
        $this->assertSame('hasta 50 $', $tabla->activeFilterChips()[0]['value']);
    }

    /** Un rango con los dos extremos vacíos no está puesto. */
    public function test_un_rango_a_medias_vacio_no_pinta_chapa(): void
    {
        $tabla = new TablaConChapas;
        $tabla->filterPrice = ['min' => '', 'max' => ''];

        $this->assertSame([], $tabla->activeFilterChips());
    }

    /**
     * Y las dos lenguas del paquete dicen lo mismo, que es lo que evita que una
     * se quede a medias: el `:min – :max` es igual en las dos, pero «desde» y
     * «hasta» son la mitad que se olvida al añadir un idioma.
     */
    public function test_el_rango_tambien_habla_ingles(): void
    {
        $this->app->setLocale('en');

        $tabla = new TablaConChapas;
        $tabla->filterPrice = ['min' => '10', 'max' => ''];

        $this->assertSame('from 10 $', $tabla->activeFilterChips()[0]['value']);
    }

    /** La propiedad que devuelve es la que `clearFilter()` acepta. */
    public function test_la_chapa_trae_la_propiedad_con_la_que_se_quita(): void
    {
        $tabla = new TablaConChapas;
        $tabla->filterPrice = ['min' => '10', 'max' => ''];

        $this->assertSame('filterPrice', $tabla->activeFilterChips()[0]['property']);
    }
}
