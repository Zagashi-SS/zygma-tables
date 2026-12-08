<?php

declare(strict_types=1);

namespace Zygma\Tables\Console;

use Zygma\Tables\Docs\InventarioDePiezas;
use Zygma\Tables\Docs\PaginaDePiezas;
use Illuminate\Console\Command;

/**
 * Escribe el inventario de piezas del motor en `docs/tablas/` (LDT-50).
 *
 * El comando no compone nada: lo compone `PaginaDePiezas`, y él sólo lo guarda.
 * Es lo que hace posible que `PiezasAlDiaTest` compruebe lo mismo sin escribir
 * en disco — si el texto saliera de aquí, el test tendría que reproducirlo y
 * entonces sólo probaría que sabe reproducirlo.
 *
 * `--check` es la misma comparación que hace el test, a mano. Existe para el día
 * en que alguien toque un componente y quiera saber qué páginas quedan viejas
 * antes de esperar a la suite.
 */
class GenerarDocsDePiezas extends Command
{
    protected $signature = 'zygma-table:docs
        {--path= : Dónde escribirlas. Por defecto, `docs/tablas` de la aplicación}
        {--check : No escribe: sale con código 1 si alguna página está desfasada}';

    protected $description = 'Genera el inventario de piezas del motor a partir del código';

    public function handle(PaginaDePiezas $paginas): int
    {
        // `--path` y no siempre `base_path()`: este comando vive en el paquete y
        // tiene dos sitios donde escribir. En una aplicación que lo consume, sus
        // propias `docs/tablas`. En el repositorio del paquete —donde
        // `base_path()` es la aplicación de juguete de Testbench y no el
        // paquete— hay que decírselo, y es lo que deja que el motor genere su
        // propia referencia sin depender de ningún consumidor.
        $destino = rtrim($this->option('path') ?: base_path('docs/tablas'), '/');

        if (! is_dir($destino)) {
            $this->components->error("No existe el directorio «{$destino}».");

            return self::FAILURE;
        }

        $desfasadas = [];
        $escritas = [];

        foreach ($paginas->todas() as $slug => $contenido) {
            $ruta = $destino.'/'.$slug.'.md';
            $actual = is_file($ruta) ? file_get_contents($ruta) : null;

            if ($actual === $contenido) {
                continue;
            }

            if ($this->option('check')) {
                $desfasadas[] = $slug.'.md'.($actual === null ? ' (no existe)' : '');

                continue;
            }

            file_put_contents($ruta, $contenido);
            $escritas[] = $slug.'.md';
        }

        if ($this->option('check')) {
            if ($desfasadas === []) {
                $this->components->info('El inventario está al día.');

                return self::SUCCESS;
            }

            $this->components->error('Estas páginas no reflejan el código:');
            foreach ($desfasadas as $pagina) {
                $this->line('  '.$pagina);
            }
            $this->newLine();
            $this->line('  Corre `php artisan zygma-table:docs` para regenerarlas.');

            return self::FAILURE;
        }

        if ($escritas === []) {
            $this->components->info('Ya estaban al día: no se tocó nada.');

            return self::SUCCESS;
        }

        foreach ($escritas as $pagina) {
            $this->components->twoColumnDetail($pagina, '<fg=green>escrita</>');
        }

        $this->newLine();
        $this->components->warn(sprintf(
            'Si hay una familia nueva, regístrala también en `Guia.php`. Las que conoce el inventario son: %s.',
            implode(', ', array_column(InventarioDePiezas::FAMILIAS, 'archivo')),
        ));

        return self::SUCCESS;
    }
}
