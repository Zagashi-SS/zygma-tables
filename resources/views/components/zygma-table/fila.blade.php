{{--
    Una fila de datos, con sus celdas.

    Vive aparte porque se pinta en dos sitios: el cuerpo de la tabla y la banda
    de la fila fijada (LDT-27). Duplicar cincuenta líneas de celdas garantizaba
    que las dos se separaran al primer retoque.

    Hereda del que la incluye todo lo que necesita —`$visibles`, `$fijada()`,
    `$casilla`, los bloques `@cell`—; lo que cambia entre los dos sitios se pasa
    explícito:

    - `$row`        el modelo.
    - `$index`      su posición, para el rayado. La banda no pasa ninguna.
    - `$destacada`  si es la banda: sin rayado y con su propio fondo.
--}}
@php $index ??= null; $destacada ??= false; @endphp

{{-- La banda se pinta con el fondo del chrome —el mismo de la cabecera y del
     pie— y no con el de una fila seleccionada, que es lo que pide el ticket:
     que se distingan sin leer nada. Marcar una casilla significa «voy a actuar
     sobre ésta»; fijar, «no la pierdas de vista». Dos gestos parecidos con
     efectos distintos que no pueden verse igual. --}}
<tr @class([
    'border-t border-line bg-panel' => ! $destacada,
    'bg-row-alt' => ! $destacada && $striped && $index % 2 === 1,
    'bg-primary-50/60 dark:bg-primary-950/40' => ! $destacada && $selectable
        && ($selectingAll || in_array((string) $row->getKey(), $selected, true)),
    'border-b-2 border-line-strong bg-panel-alt' => $destacada,
    // La fila fijada sigue en el cuerpo si cumple lo que se pidió, así que
    // aparece dos veces. Se atenúa la del cuerpo en vez de sacarla: quitarla
    // descuadraría el conteo del pie —«48 filas» con 24 a la vista— y volvería
    // a tocar la consulta, que es justo lo que la banda evita.
    //
    // La clave sale de `$pinnedRow` —la prop del componente— y no de
    // `$this->pinnedRowKey`: la tabla también se renderiza fuera de Livewire,
    // en los tests unitarios de las celdas, y ahí `$this` no existe.
    'opacity-45' => ! $destacada && ($pinnedRow ?? null)
        && (string) $row->getKey() === (string) $pinnedRow->getKey(),
])>
    {{-- En la banda, esa celda lleva el chinche en vez de la casilla.

         No es sólo por tener dónde ponerlo: la fila fijada no está en el
         resultado, así que no participa de la selección —«todas las que
         coinciden» actúa sobre lo filtrado, y ella puede no cumplir el filtro—.
         Y de paso resuelve lo que el ticket pide, que una fila fijada se
         distinga de una seleccionada sin leer nada: donde una tiene casilla, la
         otra tiene chinche. --}}
    @if ($selectable && $destacada)
        <td style="{{ $fijadaSeleccion($destacada ? 5 : 3) }}" class="w-12 px-4 py-3">
            <button
                type="button"
                wire:click="unpinRow"
                x-tooltip="{{ __('zygma-tables::table.unpin_row') }}"
                aria-label="{{ __('zygma-tables::table.unpin_row') }}"
                class="flex size-5 cursor-pointer items-center justify-center rounded text-primary-600 transition-colors hover:text-content dark:text-primary-400"
            >
                @svg('lucide-pin', 'size-4')
            </button>
        </td>
    @elseif ($selectable)
        <td style="{{ $fijadaSeleccion($destacada ? 5 : 3) }}" class="w-12 px-4 py-3">
            {{-- Con «todas las que coinciden» las casillas se
                 bloquean: la selección ya no es esta lista de
                 filas, y desmarcar una aquí no podría restarla
                 de un conjunto que nunca se materializó. Se
                 sale por «Quitar selección». --}}
            {{-- Con «todas las que coinciden» la casilla se pinta
                 marcada y **sin** `wire:model`: el binding manda
                 sobre el atributo `checked`, y como `$selected`
                 está vacío en ese modo, Livewire las desmarcaba
                 todas justo después de pintarlas. El `wire:key`
                 cambia con el modo para que no reutilice el
                 elemento del render anterior. --}}
            <input
                type="checkbox"
                wire:key="row-check-{{ $row->getKey() }}-{{ $selectingAll ? 'all' : 'own' }}"
                value="{{ $row->getKey() }}"
                @checked($selectingAll)
                @disabled($selectingAll)
                @unless ($selectingAll) wire:model.live="selected" @endunless
                aria-label="{{ __('zygma-tables::table.select_row') }}"
                @class([
                    $casilla,
                    'cursor-pointer' => ! $selectingAll,
                    // Bloqueada por «todo lo que coincide»: se
                    // apaga en vez de quedarse igual que una
                    // que sí se puede tocar.
                    'cursor-not-allowed opacity-50' => $selectingAll,
                ])
            />
        </td>
    @endif

    @foreach ($visibles as $header)
        @php $cell = 'cell_'.str_replace('.', '_', $header['index']); @endphp
        {{-- La de acciones va con `px-2` y no `px-4`: sus botones ya traen su
             propia área de pulsación, así que los 16px de cada lado sólo
             ensanchan la columna. Con tres iconos son 32px de diferencia, que
             es lo que separa una columna cómoda de una que llama la atención. --}}
        <td style="{{ $fijada($header, $destacada ? 5 : 2) }}"
            @class([
                'text-'.($header['align'] ?? 'left'), 'py-3 text-content',
                'px-2' => $header['index'] === 'action',
                'px-4' => $header['index'] !== 'action',
            ])>
            @if ($header['cell'] ?? false)
                {{ $$cell($row) }}
            @else
                {{ data_get($row, $header['index']) }}
            @endif
        </td>
    @endforeach
</tr>
