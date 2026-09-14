<?php

declare(strict_types=1);

namespace Zygma\Tables;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * El único punto de arranque del paquete. Vive aquí y no en
 * `AppServiceProvider` para que al extraer `app/ZygmaTables/**` a Composer se
 * vaya entero, sin dejar rastro en la app.
 */
class TablesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerCellDirective();
        $this->registerSummaryDirective();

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
    }

    /**
     * `@cell('status', $row) … @endcell` — el override de una celda.
     *
     * Blade no trae slots con ámbito: un `<x-slot:foo>` no puede recibir la
     * fila. La técnica es guardar un closure en el slot en vez de HTML, y que
     * la tabla lo invoque con la fila al pintar. Es lo mismo que hacen
     * `x-ts-table` y `konradkalemba/blade-components-scoped-slots`; aquí está
     * escrito para no depender de ninguno de los dos.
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
     * No lleva la comprobación contra `columns()` porque aquí no hay ambigüedad posible:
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
}
