<?php

declare(strict_types=1);

namespace Zygma\Tables\Concerns;

use Zygma\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportar a CSV lo que hay en la tabla (LDT-5).
 *
 * CSV y no XLSX en el núcleo, a propósito: `fputcsv` viene con PHP, y el
 * contrato del motor es que no pide nada más que Laravel, PHP y Livewire.
 * Quien necesite un `.xlsx` de verdad —con formatos y varias hojas— instala el
 * complemento; Excel abre este archivo sin quejarse.
 *
 * Se escribe en streaming y por lotes: un `get()` de 40.000 productos para
 * armar una cadena en memoria es cómo se tumba un servidor con un solo clic.
 *
 * Qué exporta lo dice `columns()`, igual que todo lo demás: las columnas en su
 * orden, sin la de acciones, con el texto que declare `exportUsing()`. De ahí
 * que este trait vaya siempre acompañado de `HasTable`, que es quien lo exige.
 */
trait HasExport
{
    /** Cuántas filas se traen por vuelta. Ni una fila ni todas. */
    protected int $exportChunk = 500;

    /**
     * La respuesta de descarga.
     *
     * Recibe la consulta ya filtrada —o la de la selección— porque el trait no
     * decide el alcance: lo decide quien pulsa el botón.
     */
    public function exportCsv(Builder $query, ?string $filename = null): StreamedResponse
    {
        $columnas = array_values(array_filter(
            $this->columns(),
            fn (Column $column): bool => $column->isExportable() && ! $column->isHidden(),
        ));

        $nombre = ($filename ?? 'export').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query, $columnas): void {
            $salida = fopen('php://output', 'w');

            // El BOM es lo que hace que Excel lea «Categoría» y no «CategorÃ­a».
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, array_map(fn (Column $column): string => $column->label, $columnas));

            // Orden por clave: `chunk()` pagina con OFFSET, y sin un orden
            // estable una fila puede salir dos veces o ninguna entre lotes.
            $query->reorder($query->getModel()->getQualifiedKeyName())
                ->chunk($this->exportChunk, function (Collection $filas) use ($salida, $columnas): void {
                    foreach ($filas as $fila) {
                        fputcsv($salida, array_map(
                            fn (Column $column): string => $column->exportValue($fila),
                            $columnas,
                        ));
                    }
                });

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
