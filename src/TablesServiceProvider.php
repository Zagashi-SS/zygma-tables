<?php

declare(strict_types=1);

namespace Zygma\Tables;

use Zygma\Tables\Console\GenerarDocsDePiezas;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * El único punto de arranque del paquete. Vive aquí y no en
 * `AppServiceProvider` para que al extraer `app/ZygmaTables/**` a Composer se
 * vaya entero, sin dejar rastro en la app.
 */
class TablesServiceProvider extends ServiceProvider
{
    /**
     * La lógica de las celdas editables, que la tabla pone en la página con un
     * bloque de assets de Livewire (LDT-131). Se lee del archivo una vez por
     * petición; así cada aplicación lo tiene sin tocar su Vite, como los
     * componentes de zygma-ui.
     */
    public function register(): void
    {
        $this->app->singleton('zygma-tables.celda', fn (): string => (string) file_get_contents(__DIR__.'/../resources/js/zygma-table-celda.js'));
    }

    public function boot(): void
    {
        $this->registerCellDirective();
        $this->registerSummaryDirective();
        $this->registerEditorDirective();
        $this->registerGroupDirective();

        $vistas = __DIR__.'/../resources/views';

        // Las vistas con nombre —el paginador— van por el namespace del
        // paquete: `zygma-tables::pagination.zygma-table`.
        $this->loadViewsFrom($vistas, 'zygma-tables');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'zygma-tables');

        // Y los componentes anónimos, SIN prefijo. Es lo que mantiene
        // `<x-zygma-table>` y `<x-ui.table.toolbar>` escribiéndose igual que
        // cuando el motor vivía dentro de la app: con `loadViewsFrom` a secas
        // habría que escribir `<x-zygma-tables::zygma-table>` y reescribir todas
        // las vistas de los proyectos que ya lo consumen.
        Blade::anonymousComponentPath($vistas.'/components');

        $this->publishes([
            $vistas.'/components/ui' => resource_path('views/components/ui'),
        ], 'zygma-tables-chrome');

        $this->publishes([
            __DIR__.'/../resources/css' => resource_path('css/theme'),
        ], 'zygma-tables-css');

        $this->publishes([
            __DIR__.'/../lang' => lang_path('vendor/zygma-tables'),
        ], 'zygma-tables-lang');

        $this->publishes([
            __DIR__.'/../stubs' => base_path('stubs'),
        ], 'zygma-tables-stubs');

        // El comando que genera el inventario de piezas (LDT-50).
        //
        // Vive aquí y no en la aplicación por lo mismo que todo lo demás: lo que
        // documenta son los componentes DE ESTE paquete, así que un motor que
        // no puede describirse a sí mismo depende de que su consumidor lo haga
        // — y el día que salga solo a Composer, esa descripción no viaja.
        //
        // Sólo en consola: registrar comandos en cada petición HTTP es trabajo
        // que nadie usa.
        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerarDocsDePiezas::class,
            ]);
        }
    }

    /**
     * `@cell('status', $row) … @endcell` — el override de una celda.
     *
     * Blade no trae slots con ámbito: un `<x-slot:foo>` no puede recibir la
     * fila. La técnica es guardar un closure en el slot en vez de HTML, y que
     * la tabla lo invoque con la fila al pintar. Es lo mismo que hacen
     * `x-ts-table` y `konradkalemba/blade-components-scoped-slots`; aquí está
     * escrito para no depender de ninguno de los dos (LDT-8).
     *
     * El segundo argumento nombra la variable de la fila y es opcional:
     * `@cell('status')` deja `$row` disponible igual.
     */
    private function registerCellDirective(): void
    {
        Blade::directive('cell', function (string $expression): string {
            [$name, $argument] = array_pad(
                array_map(trim(...), explode(',', $expression, 2)),
                2,
                '$row'
            );

            // El nombre puede venir con puntos (`profile.first_name`) y esos no
            // valen como sufijo de variable; la tabla normaliza igual.
            return "<?php \$__env->slot('cell_'.str_replace('.', '_', {$name}), function ({$argument}) use (\$__env) { ?>";
        });

        Blade::directive('endcell', fn (): string => '<?php }); ?>');
    }

    /**
     * `@summary('price', $total) … @endsummary` — el formato de un total.
     *
     * Mismo truco que `@cell`, con dos diferencias: recibe el valor en vez de
     * la fila, y es **opcional**. Sin bloque, la tabla imprime el número tal
     * cual; con bloque, la vista decide si eso son pesos, kilos o unidades.
     *
     * No lleva la comprobación de LDT-9 porque aquí no hay ambigüedad posible:
     * quién decide que exista un total es `->summarize()` en la columna, y un
     * bloque sin total declarado simplemente no se invoca.
     */
    private function registerSummaryDirective(): void
    {
        Blade::directive('summary', function (string $expression): string {
            [$name, $argument] = array_pad(
                array_map(trim(...), explode(',', $expression, 2)),
                2,
                '$total'
            );

            return "<?php \$__env->slot('summary_'.str_replace('.', '_', {$name}), function ({$argument}) use (\$__env) { ?>";
        });

        Blade::directive('endsummary', fn (): string => '<?php }); ?>');
    }

    /**
     * `@editor('bank') … @endeditor` — el editor de una columna editable, si la
     * vista quiere el suyo en vez del del motor (LDT-78).
     *
     * Mismo truco que `@cell`, pero sin fila: la tabla lo pinta UNA vez, en un
     * `<template>`, y la celda lo copia al abrirse. Con un catálogo de cien
     * bancos, una copia por fila pesaba más que la tabla entera. Por eso el
     * bloque no ve `$row`: edita `borrador` y puede leer `valor`, del `x-data`
     * de la celda que lo abre.
     *
     * Lo que sí ve son las variables de la vista que lo declara, y a
     * diferencia de `@cell` hace falta: el catálogo de un desplegable sale de
     * ahí (`:options="$bancos"`), y un closure sólo ve lo que captura.
     */
    private function registerEditorDirective(): void
    {
        Blade::directive('editor', fn (string $expression): string => "<?php \$__vistaDelEditor = get_defined_vars(); \$__env->slot('editor_'.str_replace('.', '_', {$expression}), function () use (\$__env, \$__vistaDelEditor) { extract(\$__vistaDelEditor, EXTR_SKIP); ?>");

        Blade::directive('endeditor', fn (): string => '<?php }); ?>');
    }

    /**
     * `@group($row, $columna) … @endgroup` — el override del separador.
     *
     * Misma técnica que `@cell`: un closure guardado en el slot, que la tabla
     * invoca con la PRIMERA fila del grupo. Con ella la vista alcanza tanto la
     * clave como la relación, que es lo que hace falta para pintar el retrato
     * de quien encabeza — la foto de la persona, el logotipo del banco— en vez
     * del icono genérico de la columna.
     *
     * Es uno solo y no uno por columna agrupable: el separador es la misma
     * pieza se agrupe por lo que se agrupe, y quien lo pinta decide qué hacer
     * con `$group->groupKey()`. Uno por columna obligaría a escribir el mismo
     * bloque dos veces en la tabla que ofrece dos criterios (LDT-44).
     *
     * Sin bloque, la tabla pinta el icono de la columna y el rótulo, que es lo
     * que sirve para la mayoría.
     */
    private function registerGroupDirective(): void
    {
        Blade::directive('group', function (string $expression): string {
            // Dos argumentos: la primera fila del grupo y la COLUMNA por la que
            // se agrupa. La segunda hace falta porque una tabla puede ofrecer
            // varios criterios y el separador se pinta distinto según cuál esté
            // puesto —el retrato de una persona no es el logotipo de un banco—.
            // El bloque corre en el ámbito de la vista, así que no alcanza las
            // variables de la tabla si no se le pasan.
            [$fila, $columna] = array_pad(
                array_map(trim(...), explode(',', $expression, 2)),
                2,
                '$columna'
            );

            $fila = $fila === '' ? '$row' : $fila;

            return "<?php \$__env->slot('zygma-table_grupo', function ({$fila}, {$columna}) use (\$__env) { ?>";
        });

        Blade::directive('endgroup', fn (): string => '<?php }); ?>');
    }
}
