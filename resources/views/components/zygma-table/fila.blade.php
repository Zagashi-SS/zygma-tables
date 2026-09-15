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
    'relative border-t border-line bg-panel' => ! $destacada,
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
])
    {{-- El estado de la ficha vive en Alpine y no en un atributo puesto a mano.
         Livewire reconstruye la fila con lo que el servidor le manda, y el
         servidor no sabe que estaba abierta: cualquier actualización —pulsar un
         interruptor de la propia fila, ordenar, filtrar— la cerraba de golpe.
         Alpine sobrevive al morph porque el elemento se conserva, así que el
         despliegue aguanta lo que dure la fila. --}}
    x-data="{ abierta: false }"
    :data-abierta="abierta ? '' : null"
    {{-- Como ficha, toda la fila abre. En una tabla el chevrón es un botón
         entre otros; como ficha es el único gesto que la caja ofrece, y pedir
         que se acierte en él cuando la caja entera no hace nada más es pedir
         puntería para la única acción disponible.

         Delega en el chevrón en vez de repetir su lógica, y de paso hereda su
         `aria-expanded` y su rotación. Que ese botón esté visible ES la
         condición de estar en modo ficha —lo enciende la misma consulta de
         contenedor—, así que en una tabla esto no hace nada.

         No se dispara sobre nada que ya haga algo al pulsarlo, ni cuando se
         está seleccionando texto: arrastrar para copiar una CLABE no puede
         acabar abriendo la ficha. --}}
    @click="
        if ($event.target.closest('a, button, input, select, textarea, label')) return;
        if (String(window.getSelection() ?? '').length) return;
        if (! $refs.desplegar || $refs.desplegar.offsetParent === null) return;
        abierta = ! abierta;
    "
>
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
        {{-- `data-label` lleva el rótulo de la columna a la celda para que la
             piel de fichas lo pueda pintar delante del dato. Va SIEMPRE, no
             solo en móvil: un atributo condicionado a un breakpoint obligaría
             a re-renderizar al cambiar de tamaño, y el CSS ya decide solo si
             lo usa (LDT-45). --}}
        @php
            // La primera columna que no sea la de acciones identifica la fila:
            // es la que encabeza la ficha y la que se fija al desplazar. Sale
            // del orden declarado y no de una prop, porque quien decide qué
            // identifica una fila ya lo decidió al ordenar sus columnas.
            $esIdentidad = $header['index'] === ($identidad ?? null);
            $esAcciones = $header['index'] === 'action';
        @endphp

        <td data-label="{{ $header['label'] }}"
            @if ($esIdentidad) data-identidad @endif
            @if ($esAcciones) data-acciones @endif
            style="{{ $fijada($header, $destacada ? 5 : 2) }}"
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

            {{-- El disparador vive DENTRO de la celda de identidad y no como
                 hijo de `<tr>`: una fila solo admite `<td>`/`<th>`, y el parser
                 de HTML expulsa cualquier otra cosa fuera de la tabla —el botón
                 desaparecía sin error—.

                 Es un `<button>` real con `aria-expanded`, y NO se apoya en
                 `aria-controls`: JAWS dejó de anunciar esa relación por defecto
                 en 2019, así que un patrón que dependa de ella no comunica
                 nada. Su nombre lleva la identidad de la fila para que en una
                 lista de veinte no haya veinte «Ver detalle» iguales.

                 Sigue siendo el disparador del teclado y del lector de
                 pantalla; para el dedo lo es la ficha entera. Por eso puede
                 medir lo que mide un icono en vez de los 44px de un objetivo
                 táctil: la regla de tamaño mínimo se cumple por el control
                 equivalente, que es la caja de alrededor. --}}
            @if ($esIdentidad)
                <button
                    type="button"
                    x-ref="desplegar"
                    class="zygma-table-desplegar absolute right-2.5 top-2 hidden size-9 cursor-pointer items-center justify-center rounded-lg text-content-subtle transition-colors hover:bg-panel-alt hover:text-content"
                    :aria-expanded="abierta.toString()"
                    aria-label="{{ __('zygma-tables::table.card.expand', ['row' => \Illuminate\Support\Str::limit(strip_tags((string) data_get($row, $header['index'])), 40)]) }}"
                    @click="abierta = ! abierta"
                >
                    @svg('lucide-chevron-down', 'size-4 transition-transform', [':class' => "abierta && 'rotate-180'"])
                </button>
            @endif
        </td>
    @endforeach

</tr>
