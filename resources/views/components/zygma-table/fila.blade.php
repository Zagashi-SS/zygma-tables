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
    - `$highlight`  la clave de la fila que se señala al llegar, si hay alguna.
--}}
@php
    $index ??= null;
    $destacada ??= false;
    $highlight ??= null;

    // Se compara como texto porque la clave puede ser entero, uuid o ulid, y
    // `==` entre un entero y un uuid que empieza por dígitos da sorpresas.
    $resaltada = $highlight !== null
        && (string) $row->getKey() === (string) $highlight;

    // Marcada no se rellena: la casilla ya lo dice, y un relleno translúcido
    // dejaba ver lo que pasaba por debajo y partía en dos colores el bloque de
    // una fila desplegada. Lo que queda es una barra al borde (`_prefijas.css`).
    // Las celdas de esta fila que hay que corregir (LDT-81), una consulta por fila.
    // La tabla ya los pidió, para las celdas combinadas (LDT-108); la banda de
    // la fila fijada no pasa por ahí.
    $problemas ??= $problemasDe($row);

    $marcada = ! $destacada && $selectable
        && ($selectingAll || in_array((string) $row->getKey(), $selected, true));
@endphp

{{-- La banda se pinta con el fondo del chrome —el mismo de la cabecera y del
     pie— y no con el de una fila seleccionada, que es lo que pide el ticket:
     que se distingan sin leer nada. Marcar una casilla significa «voy a actuar
     sobre ésta»; fijar, «no la pierdas de vista». Dos gestos parecidos con
     efectos distintos que no pueden verse igual. --}}
<tr @if ($marcada) data-marcada @endif @if ($sigueLaAnterior ?? false) data-sigue @endif @class([
    // Donde empieza otro grupo de filas seguidas (LDT-104).
    'zygma-table-corte-filas' => $cortaFilas ?? false,
    'zygma-table-fila-resaltada' => $resaltada,
    'zygma-table-fila-clicable cursor-pointer' => (bool) $rowClick,
    'relative border-t border-line bg-panel' => ! $destacada,
    'bg-row-alt' => ! $destacada && $striped && $index % 2 === 1,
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
         acabar abriendo la ficha.

         En modo tabla, con `rowClick`, pulsar la fila llama a ese método con su
         clave (LDT-57). La celda de acciones tampoco cuenta: su hueco rodea al
         menú y un clic que falla el «⋮» no debe abrir otra cosa. Ni una celda
         editable: pulsarla es para editarla, y abrir además el detalle o
         plegar la ficha se lo llevaría por delante (LDT-75). --}}
    @click="
        if ($event.target.closest('a, button, input, select, textarea, label, [data-acciones], [data-editable]')) return;
        if (String(window.getSelection() ?? '').length) return;
        if (getComputedStyle($el).display !== 'table-row') { abierta = ! abierta; return; }
        @if ($rowClick) $wire.call({{ \Illuminate\Support\Js::from($rowClick) }}, {{ \Illuminate\Support\Js::from($row->getKey()) }}); @endif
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
        <td style="{{ $fijadaSeleccion($destacada ? 5 : 3) }}" data-seleccion class="w-8 px-2 text-center py-3">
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
        {{-- En una tabla que edita, la casilla es una celda más de la rejilla
             (LDT-86): se llega con las flechas como a cualquier otra y
             Espacio la marca. La casilla no es parada de Tab por su cuenta:
             la rejilla tiene una sola, la celda activa. --}}
        <td style="{{ $fijadaSeleccion($destacada ? 5 : 3) }}" data-seleccion
            @if ($rejilla)
                data-celda data-fila="{{ $row->getKey() }}" data-columna="_seleccion" data-orden="-1"
                x-bind:tabindex="esActiva($el) ? 0 : -1"
                x-bind:data-activa="esActiva($el)"
                x-on:keydown.space="if ($event.target === $el) { $event.preventDefault(); $el.querySelector('input:not(:disabled)')?.click(); }"
            @endif
            @class([
                'w-8 px-2 text-center py-3',
                // Activa, el recuadro de lo que no se edita: punteado (LDT-92),
                // o en modo hoja el mismo sólido de las editables (LDT-95).
                // Con `isolate` sus planos se quedan en la celda: suelta, el
                // recuadro se pintaba sobre la cabecera fija al bajar.
                'relative isolate outline-none data-activa:after:pointer-events-none data-activa:after:absolute data-activa:after:inset-0 data-activa:after:border-2' => $rejilla,
                'data-activa:after:z-[1] data-activa:after:border-dashed data-activa:after:border-content-muted' => $rejilla && ! $sheet,
                'data-activa:after:z-[12] data-activa:after:border-[var(--ui-primary-500,var(--color-primary-500))]' => $rejilla && $sheet,
            ])>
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
            {{-- `indeterminate` es una PROPIEDAD del elemento y no un atributo:
                 no existe forma de escribirlo en HTML, así que lo pone Alpine
                 al montar. Y el estado entra en el `wire:key` para que el morph
                 de Livewire recree el elemento cuando cambie — si reutilizara
                 el mismo, `x-init` no volvería a correr y el guion se quedaría
                 pegado después de soltar la última hija (LDT-55). --}}
            <input
                type="checkbox"
                wire:key="row-check-{{ $row->getKey() }}-{{ $selectingAll ? 'all' : 'own' }}-{{ $estadoHijas ?? 'x' }}"
                @if (($estadoHijas ?? null) === 'partial')
                    x-init="$el.indeterminate = true"
                @endif
                value="{{ $row->getKey() }}"
                @checked($selectingAll)
                @disabled($selectingAll)
                @unless ($selectingAll) wire:model.live="selected" @endunless
                @if ($rejilla) tabindex="-1" @endif
                {{-- Shift+clic marca o desmarca, como la que se pulsa, todas
                     las de la página desde la última pulsada (LDT-86). Se
                     manda la lista entera de una vez, y el clic se anula para
                     que el `wire:model` no mande además la suya. La última
                     pulsada va en una propiedad de la tabla y no en un
                     atributo, que el morph borraría. Anulado, el navegador
                     devuelve la casilla a como estaba al acabar el clic, y
                     Livewire no repinta la que tiene el foco: se repone tras
                     ese paso. --}}
                x-on:click="
                    const tabla = $el.closest('table');
                    const ancla = tabla._anclaSeleccion;
                    tabla._anclaSeleccion = $el.value;
                    if (! $event.shiftKey || ancla === undefined || ancla === $el.value) return;
                    const casillas = [...tabla.querySelectorAll('td[data-seleccion] input[type=checkbox]:not(:disabled)')];
                    const desde = casillas.findIndex((c) => c.value === ancla);
                    if (desde < 0) return;
                    $event.preventDefault();
                    const hasta = casillas.indexOf($el);
                    const rango = casillas.slice(Math.min(desde, hasta), Math.max(desde, hasta) + 1).map((c) => c.value);
                    const marcar = $el.checked;
                    setTimeout(() => $el.checked = marcar);
                    $wire.set('selected', marcar ? [...new Set([...$wire.selected, ...rango])] : $wire.selected.filter((k) => ! rango.includes(String(k))));
                "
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

    {{-- El chevrón que despliega las hijas, en columna propia pegada a la de
         casillas (LDT-55). Dentro de la identidad empujaba el nombre, y el
         gesto caía en un sitio distinto en cada tabla.

         En la banda de la fila fijada la celda va vacía: esa fila no está en
         el resultado, así que desplegarla abriría filas hijas bajo algo que
         el cuerpo ya muestra por su cuenta.

         `aria-expanded` y no `aria-controls`: JAWS dejó de anunciar esa
         relación por defecto en 2019, y el nombre lleva la identidad de la
         fila para que veinte filas no den veinte «Desplegar» iguales. --}}
    @if ($expandible ?? false)
        <td style="{{ $fijadaDespliegue($destacada ? 5 : 3) }}" data-despliegue class="w-6 px-0 py-3 text-left">
            @unless ($destacada)
                <button
                    type="button"
                    {{-- Abrir va directo; cerrar primero apaga las hijas con
                         su transición y después le pide al servidor quitarlas,
                         que si no desaparecen de golpe. --}}
                    x-on:click="
                        const clave = @js((string) $row->getKey());
                        const hijas = $el.closest('tbody').querySelectorAll(`[data-hija-de='${CSS.escape(clave)}']`);
                        if ($el.getAttribute('aria-expanded') !== 'true' || hijas.length === 0 || matchMedia('(prefers-reduced-motion: reduce)').matches) {
                            $wire.toggleChildRows(clave);
                            return;
                        }
                        hijas.forEach((fila) => fila.setAttribute('data-saliendo', ''));
                        setTimeout(() => $wire.toggleChildRows(clave), 150);
                    "
                    aria-expanded="{{ $childAbierta ?? false ? 'true' : 'false' }}"
                    aria-label="{{ __('zygma-tables::table.toggle_children', ['row' => data_get($row, $identidad)]) }}"
                    class="inline-flex size-6 cursor-pointer items-center justify-center rounded align-middle text-content-subtle transition-colors hover:bg-panel-alt hover:text-content"
                >
                    {{-- La rotación se resuelve en el servidor y no con Alpine:
                         quién está desplegada lo sabe el componente, que es
                         quien guarda `openChildRows`. --}}
                    @svg('lucide-chevron-right', 'size-4 transition-transform duration-150'.(($childAbierta ?? false) ? ' rotate-90' : ''))
                </button>
            @endunless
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

            // Nunca en la banda: la fila fijada sale también en el cuerpo, y
            // editar una de las dos dejaría la otra con el dato viejo. Y sólo
            // en las filas que lo dejen, si la columna lo decide por fila
            // (LDT-102): en las demás es de sólo lectura.
            $editable = ! $destacada && ($header['editable'] ?? null) !== null
                && (($header['editableIf'] ?? null) === null || ($header['editableIf'])($row));

            // En una tabla que edita, cada celda de datos se recorre con el
            // teclado (LDT-71). Las acciones no: sus botones ya tienen foco
            // propio. Ni la banda, por lo mismo que no se edita.
            $navegable = $rejilla && ! $destacada && ! $esAcciones;

            // Una columna de todo el grupo de filas (LDT-104): en la primera
            // fila, una sola celda que abarca las del grupo (LDT-106); en las
            // que siguen, una copia de sólo lectura para las fichas, donde no
            // hay `rowspan`. En modo tabla la copia ni se ve ni se recorre.
            $compartida = ($header['sharedInRowGroup'] ?? false) && ! $destacada;
            $esCopia = $compartida && ($sigueLaAnterior ?? false);
            $combinada = $compartida && ! $esCopia && ($abarca ?? 1) > 1;
            if ($esCopia) {
                $editable = false;
                $navegable = false;
            }

            $clave = $navegable ? (string) $row->getKey() : null;
            $problema = $problemas[$header['index']] ?? null;
            // La combinada junta los motivos de su columna en todas las filas
            // que cubre (LDT-108): un alias que choca en la segunda también es
            // suyo, y sin esto pasaba sin marca.
            if ($combinada) {
                $problema = collect($problemasDelGrupo ?? [])->pluck($header['index'])->filter()->unique()->implode(' · ') ?: null;
            }
            // Su lugar entre las columnas, para que el teclado ordene una fila
            // que lleva celdas combinadas de otra más arriba (LDT-106).
            $orden = $loop->index;
            // Un texto de varias líneas enseña sólo la primera (LDT-111).
            $multilinea = $header['multiline'] ?? false;
            $primeraLinea = fn (mixed $texto): mixed => $multilinea && is_string($texto) ? explode("\n", $texto, 2)[0] : $texto;

        @endphp

        <td data-label="{{ $header['label'] }}"
            @if ($esIdentidad) data-identidad @endif
            @if ($esCopia) data-copia @endif
            @if ($combinada) rowspan="{{ $abarca }}" data-cubre="{{ implode(' ', $cubre) }}" @endif
            @if ($esAcciones) data-acciones @endif
            @if ($navegable)
                data-fila="{{ $clave }}" data-columna="{{ $header['index'] }}"
                {{-- Seleccionada es la activa y las del rango (LDT-135). --}}
                x-bind:aria-selected="esActiva($el) || enRango($el) ? 'true' : 'false'"
                x-bind:data-en-rango="enRango($el)"
                {{-- La editable lleva el foco en su caja, `celda.blade.php`. --}}
                @unless ($editable)
                    data-celda aria-readonly="true" data-orden="{{ $orden }}" x-bind:tabindex="esActiva($el) ? 0 : -1"
                    x-bind:data-activa="esActiva($el)"
                @endunless
            @endif
            {{-- La celda que hay que corregir (LDT-81): su motivo en
                 `data-tooltip`, que la app monta fuera de la caja con scroll,
                 y para quien no ve el anillo, en la descripción de la celda. --}}
            @if ($problema !== null)
                data-a-corregir data-tooltip="{{ $problema }}" aria-invalid="true" aria-description="{{ $problema }}"
            @endif
            style="{{ $fijada($header, $destacada ? 5 : 2) }}"
            @class([
                'text-'.($header['align'] ?? 'left'), 'py-3 text-content',
                // La primera línea de un texto largo, cortada (LDT-111). La
                // editable la corta en su caja, `celda.blade.php`.
                'truncate' => $multilinea && ! $editable,
                'px-2' => $header['index'] === 'action',
                'px-4' => $header['index'] !== 'action',
                // El rango, con el acento del tema (LDT-135). Sombra interior y
                // no fondo: la columna fija tiene que seguir siendo opaca.
                'data-en-rango:shadow-[inset_0_0_0_9999px_color-mix(in_oklab,var(--ui-primary-500,var(--color-primary-500))_14%,transparent)]' => $navegable,
                // Activa y sin editor, el recuadro punteado (LDT-92): se llega,
                // pero no se escribe.
                'outline-none data-activa:after:pointer-events-none data-activa:after:absolute data-activa:after:inset-0 data-activa:after:border-2' => $navegable && ! $editable,
                'data-activa:after:z-[1] data-activa:after:border-dashed data-activa:after:border-content-muted' => $navegable && ! $editable && ! $sheet,
                // En modo hoja (LDT-95), el mismo recuadro sólido de las
                // editables: en Excel, el punteado es «copiado», y el gris se
                // perdía al recorrer. Sigue sin abrir editor.
                'data-activa:after:z-[12] data-activa:after:border-[var(--ui-primary-500,var(--color-primary-500))]' => $navegable && ! $editable && $sheet,
                // El editor la cubre de borde a borde (LDT-76).
                // Contiene el recuadro de la activa, el editor y la esquina de
                // «a corregir», que son absolutos. Con `isolate` sus planos se
                // ordenan dentro de la celda —la esquina sobre el editor— y no
                // contra la tabla: desplazada bajo las columnas fijas, la
                // esquina asomaba por encima de ellas (LDT-92). Mientras se
                // edita sube un plano, para que el error que flota debajo
                // tape la fila siguiente.
                'relative isolate focus-within:z-[3]' => $editable || $navegable || $problema !== null,
                // Un anillo por dentro y no un borde: los bordes de la celda los
                // pone la piel, a veces con `!`, y el anillo no compite con ellos.
                // La esquina roja de un comentario de Excel, y un tinte (LDT-92).
                // Un anillo rojo se confundía con el recuadro de la activa: el
                // acento y el rojo dan 1.31:1 entre sí en claro.
                'bg-danger/6 before:absolute before:right-0 before:top-0 before:size-2.5 before:bg-danger before:[clip-path:polygon(0_0,100%_0,100%_100%)]' => $problema !== null,
                // La esquina, sobre el editor; en modo hoja, también sobre el
                // recuadro de la activa, que va en el plano 12 (LDT-94).
                'before:z-[11]' => $problema !== null && ! $sheet,
                'before:z-[13]' => $problema !== null && $sheet,
                // Donde empieza un grupo de columnas, la línea más marcada (LDT-90).
                'zygma-table-inicio-grupo' => $header['groupStart'] ?? false,
            ])>
            @if ($editable)
                @include('zygma-tables::components.zygma-table.celda')
            @elseif ($header['cell'] ?? false)
                {{ $$cell($row) }}
            {{-- Una columna editable que aquí no se edita —esa fila no lo deja,
                 o quien mira no tiene el permiso— se lee como la editable, y
                 no con el dato crudo: la clave del select, la fecha en ISO, un
                 1 por casilla (LDT-102). --}}
            @elseif (($header['editType'] ?? null) === 'checkbox')
                <input type="checkbox" disabled @checked(data_get($row, $header['index']))
                    aria-label="{{ $header['label'] }}" class="{{ $casilla }} align-middle" />
            @elseif ($header['editType'] ?? null)
                {{ $primeraLinea(\Zygma\Tables\Column::readText($header['editType'], \Zygma\Tables\Column::editorValue($header['editType'], data_get($row, $header['index'])), $header['editType'] === 'select' ? \Zygma\Tables\Column::optionsFor($header['options'] ?? [], $row) : [])) }}
            @else
                {{ $primeraLinea(data_get($row, $header['index'])) }}
            @endif
        </td>
    @endforeach

</tr>
