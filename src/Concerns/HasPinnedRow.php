<?php

namespace Zygma\Tables\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Fijar una fila arriba mientras se navega la tabla (LDT-27).
 *
 * **Qué significa fijar aquí.** La fila fijada NO entra en el resultado: se
 * pinta en una banda propia, pegada bajo la cabecera y separada del cuerpo. Esa
 * es la decisión del ticket, y es la que hace que las otras dos no hagan falta:
 *
 * - Si fuera sólo `position: sticky` dentro del cuerpo, la fila desaparecería al
 *   cambiar de página —está en la 3, tú en la 1— y la función serviría de poco.
 * - Si se inyectara en el resultado, se rompería lo único que la tabla promete
 *   sin excepción —lo que ves es lo que cumple lo que pediste— y los totales del
 *   pie dejarían de cuadrar con las filas de debajo.
 *
 * Fuera del cuerpo sobrevive a filtros, búsqueda y paginación, el cuerpo sigue
 * siendo exactamente lo filtrado, el pie sigue cuadrando y no contradice el
 * orden, porque no está dentro de él.
 *
 * **No se recuerda entre visitas**, y es deliberado: `CONTEXTO.md` separa «cómo
 * quiero ver la tabla» —columnas, anchos, fijadas: eso sí se guarda— de «qué le
 * pregunto a los datos ahora» —orden, filtros, búsqueda: eso no—. Fijar una fila
 * cae del segundo lado: es sobre este registro, hoy.
 *
 * **Una sola.** Varias empiezan a ser otra tabla encima de la tabla, y no hay
 * caso todavía que lo pida.
 */
trait HasPinnedRow
{
    /**
     * La clave de la fila fijada, o `null`.
     *
     * Se llama `…Key` y no `pinnedRow` porque Livewire vuelca las propiedades
     * públicas en la vista, y ahí `$pinnedRow` es el modelo ya resuelto: con el
     * mismo nombre, la propiedad pisaba a la fila y el Blade recibía una cadena
     * donde esperaba un registro.
     *
     * `string` y no `int` por LDT-6: hay tablas con clave UUID y ULID, y tipar
     * esto como entero las rompe en silencio —PHP coacciona `"12"` a `12` sin
     * quejarse, así que el error sólo aparece con la primera clave no numérica.
     */
    public ?string $pinnedRowKey = null;

    /** Fijar la fila, o soltarla si ya lo estaba. */
    public function togglePinnedRow(string|int $key): void
    {
        $key = (string) $key;

        $this->pinnedRowKey = $this->pinnedRowKey === $key ? null : $key;
    }

    public function unpinRow(): void
    {
        $this->pinnedRowKey = null;
    }

    public function hasPinnedRow(): bool
    {
        return $this->pinnedRowKey !== null;
    }

    /**
     * Trae la fila fijada, o `null` si no hay ninguna o ya no existe.
     *
     * Recibe la consulta base —la del universo, sin búsqueda ni filtros: ese es
     * justo el punto— igual que `summarize()`. Le encadena lo que las columnas
     * necesitan para pintarse, porque si no la banda saldría con las relaciones
     * y los agregados vacíos mientras el cuerpo los muestra.
     */
    protected function resolvePinnedRow(Builder $query): ?Model
    {
        if ($this->pinnedRowKey === null) {
            return null;
        }

        $query = $this->applyAggregates($this->applyEagerLoads(clone $query));

        $fila = $query->whereKey($this->pinnedRowKey)->first();

        // Si dejó de existir —la borraron, o cambió el universo a «eliminados»—
        // se suelta el chinche en vez de dejar apuntando a un fantasma: el
        // usuario vería la banda vacía sin poder quitarla.
        if ($fila === null) {
            $this->pinnedRowKey = null;
        }

        return $fila;
    }
}
