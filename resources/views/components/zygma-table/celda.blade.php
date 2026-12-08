{{--
    El contenido de una celda editable (LDT-70, LDT-72).

    `fila.blade.php` la incluye dentro del `<td>` cuando la columna declara
    `editable()` y quien mira tiene el permiso: eso ya viene resuelto en
    `$header['editable']`. Fuera de la celda no cambia nada, así que una tabla
    que no edita pinta exactamente lo mismo que antes.

    Texto, número y fecha se editan en un campo: se entra con doble clic,
    Enter o F2, o escribiendo —en texto y número la tecla pulsada es el primer
    carácter, como en una hoja de cálculo—. Enter confirma y baja, Tab
    confirma y avanza, perder el foco confirma y Escape deshace. La fecha no
    confirma al cambiar: el campo nativo dispara `change` a mitad de escribir.
    Con un editor propio sí (LDT-97): el calendario de zygma-ui sólo escribe al
    decidir.

    El select se comporta según cómo se abrió. Con doble clic abre su lista y
    elegir confirma. Con el teclado se queda cerrado: las flechas cambian el
    borrador, y Enter, Tab o perder el foco confirman, como en el texto. No hay
    forma fiable de confirmar al elegir desde el teclado: con la lista cerrada,
    Chrome dispara `change` en cada flecha, y con la lista abierta Escape la
    cierra disparando `change` con la opción resaltada —se vio en el E2E—, así
    que cancelar habría guardado. Sus opciones vienen de la tabla.

    La casilla no tiene modo de edición: clic sobre ella, o Espacio sobre la
    celda, la cambia y guarda. Si falla, vuelve a lo que era y dice por qué.
    Guarda al cambiar `borrador`, venga de donde venga (LDT-98): así la de la
    vista, que sólo enlaza `borrador`, guarda como la nativa, y ninguna dos
    veces.

    Moverse entre celdas sin editar es cosa de la tabla, que es la que sabe
    cuál está activa (LDT-71); de ella salen también `enOtraFila()`,
    `llegarPorTab()` —la editable vecina, apuntando que se llega a ella— y
    `opciones`.

    Guardar vuelve a pintar la tabla, así que lo que se ve después es lo del
    servidor, con su `@cell`. El `wire:key` lleva el valor para que un valor
    distinto sea otro elemento, con `valor` nuevo: Alpine no relee `x-data`
    de un elemento que el morph conserva. Fallar no pinta —`updateCell()`
    llama a `skipRender()`—, y la celda se queda abierta con lo escrito.

    Hereda de `fila.blade.php`: `$row`, `$header`, `$clave` y el bloque `@cell`.
--}}
@php
    $tipo = $header['editable'];
    // Lo que se reemplaza no se lee siquiera: ni el `x-data` ni el `wire:key`
    // pueden llevar lo que no se tiene. Con los últimos dígitos a la vista en
    // la máscara, el crc32 de un celular bastaría para recuperarlo.
    $reemplaza = $header['replace'] ?? false;
    $crudo = $reemplaza ? null : data_get($row, $header['index']);
    // Lo que recibe el editor, y lo que se lee sin editar cuando no hay
    // `@cell`. Los calcula `Column`, que los comparte con la celda de sólo
    // lectura: una misma columna enseña lo mismo en todas sus filas (LDT-102).
    $valor = \Zygma\Tables\Column::editorValue($tipo, $crudo);
    // Un select puede tener las opciones de cada fila (LDT-105). Ésas viajan en
    // su celda, como lista `{value, label}`, la forma que lee `options-from`
    // del combobox de zygma-ui; las de la columna, una vez en la tabla.
    $opcionesDeLaFila = $tipo === 'select' ? \Zygma\Tables\Column::optionsFor($header['options'] ?? [], $row) : [];
    $opcionesDeFila = $tipo === 'select' && ! is_array($header['options'] ?? [])
        ? collect($opcionesDeLaFila)->map(fn (string $rotulo, string|int $clave): array => ['value' => (string) $clave, 'label' => $rotulo])->values()->all()
        : null;
    // Y van en el `wire:key`: cambian sin que cambie el valor —al cambiar el
    // Banco de la fila—, y Alpine no relee el `x-data` de un elemento que el
    // morph conserva.
    $visible = $tipo === 'checkbox' ? '' : \Zygma\Tables\Column::readText($tipo, $valor, $opcionesDeLaFila);
    // Un texto de varias líneas enseña sólo la primera (LDT-111).
    $multilinea = $header['multiline'] ?? false;
    if ($multilinea) {
        $visible = explode("\n", $visible, 2)[0];
    }
    // El título del editor de esta fila, si la columna lo da (LDT-111).
    $contexto = ($header['editorContext'] ?? null) ? ($header['editorContext'])($row) : null;
    $escribe = in_array($tipo, ['text', 'number'], true);
    // Hasta dónde deja escribir, sacado de las reglas (LDT-88).
    $limites = $header['limits'] ?? ['maxlength' => null, 'inputmode' => null, 'digits' => false];
    $soloDigitos = $escribe && $limites['digits'];
    $limitado = $escribe && ($limites['maxlength'] !== null || $soloDigitos);
    // Lo que se avisa cuando algo no entra (LDT-89).
    $limite = [
        'max' => $limites['maxlength'],
        'digitos' => $soloDigitos,
        'avisos' => [
            'maximo' => $limites['maxlength'] === null ? null : __($soloDigitos ? 'zygma-tables::table.editor.max_digits' : 'zygma-tables::table.editor.max_chars', ['n' => $limites['maxlength']]),
            'digitos' => __('zygma-tables::table.editor.digits_only'),
        ],
    ];
    $campoDeError = 'cells.'.$row->getKey().'.'.$header['index'];
    // El editor lo pone la vista con `@editor` (LDT-78); la tabla pinta el
    // molde una vez y esta celda lo copia al abrirse. La casilla no se abre:
    // copia el suyo al montarse y queda siempre a la vista (LDT-98).
    $bloqueEditor = 'editor_'.str_replace('.', '_', $header['index']);
    $editorPropio = $tipo !== 'checkbox' && isset($$bloqueEditor);
    $casillaPropia = $tipo === 'checkbox' && isset($$bloqueEditor);
    // El error y el aviso van encima de la celda si algo crece debajo: el
    // editor de varias líneas (LDT-111) o el panel de un editor propio —el
    // calendario, el buscador—, que va al `body` y gana a cualquier `z-index`
    // de dentro del `td` (LDT-132). El límite: cerca del borde inferior el
    // panel se voltea hacia arriba y vuelve a taparlos; si llega a molestar,
    // la salida es sacar los dos a la capa superior con `popover`.
    $arriba = $multilinea || $editorPropio;
    // Un editor propio en una columna que no se escribe —un select— recibe
    // por `tecleado` la tecla con la que se abrió (LDT-93): un selector
    // predictivo la pone en su buscador. En texto y número va en `borrador`.
    $guardaTecleado = $editorPropio && ! $escribe;
    // Lo que la lógica de la celda necesita de ésta (LDT-131). La lógica va
    // aparte, una vez por página: `resources/js/zygma-table-celda.js`.
    $datos = [
        'tipo' => $tipo,
        'indice' => $header['index'],
        'clave' => $row->getKey(),
        'campoDeError' => $campoDeError,
        'valor' => $valor,
        'limite' => $limite,
        'opcionesDeFila' => $opcionesDeFila,
        'contexto' => $contexto,
        'reemplaza' => $reemplaza,
        'escribe' => $escribe,
        'guardaTecleado' => $guardaTecleado,
        // Con un editor propio, en un select o una fecha decidir guarda (LDT-78, LDT-97).
        'guardaAlDecidir' => $editorPropio && in_array($tipo, ['select', 'date'], true),
        // Lo que copia una casilla (LDT-113).
        'si' => __('zygma-tables::table.editor.yes'),
        'no' => __('zygma-tables::table.editor.no'),
    ];
@endphp

<div
    wire:key="celda-{{ $row->getKey() }}-{{ $header['index'] }}@unless ($reemplaza)-{{ crc32((string) $valor) }}@endunless{{ $opcionesDeFila !== null ? '-'.crc32(json_encode($opcionesDeFila)) : '' }}"
    data-editable
    data-celda
    data-fila="{{ $clave }}"
    data-columna="{{ $header['index'] }}"
    data-orden="{{ $orden }}"
    @if ($header['openOnArrival'] ?? false) data-abre-al-llegar x-on:zygma-table-abrir="abrir(null, true)" @endif
    x-bind:tabindex="esActiva($el) ? 0 : -1"
    {{-- El recuadro de la activa cuelga de este atributo y no del foco
         (LDT-92): se ve también con el foco en un panel teletransportado. --}}
    x-bind:data-activa="esActiva($el)"
    x-bind:data-con-error="error !== null"
    {{-- Copiar como texto, sin editar (LDT-113). Pegar es de la tabla, que
         reparte un bloque entre varias celdas (LDT-118); una de varias líneas
         se lo avisa, para tomar una nota copiada como un solo valor. --}}
    x-on:copy="copiar($event)"
    @if ($multilinea) data-multilinea @endif
    {{-- El aviso de un pegado se va con el foco. Editando, es del editor y
         se va al cerrarlo (LDT-89). --}}
    x-on:focusout="if (! editando && ! $root.contains($event.relatedTarget)) aviso = null"
    {{-- El id del aviso de error, único en la página aunque haya dos tablas:
         el campo lo nombra en `aria-describedby` (LDT-129). --}}
    x-id="['zygma-table-error']"
    {{-- La lógica es `zygmaTableCelda`, registrada una vez por página desde
         `resources/js/zygma-table-celda.js` (LDT-131); aquí sólo va lo de esta
         celda. Antes cada una llevaba los 16 KB de la lógica en su `x-data`. --}}
    x-data="zygmaTableCelda(@js($datos))"
    @if ($tipo === 'checkbox')
        {{-- Sólo sobre la celda: si el foco está en la casilla, Espacio ya la
             cambia por su cuenta, y atenderlo aquí también la cambiaría dos
             veces. --}}
        x-on:keydown.space="if ($event.target === $root) { $event.preventDefault(); if (! enviando) borrador = ! borrador; }"
    @else
        x-on:dblclick="abrir(null, true)"
        {{-- Con `edit-on-click`, el clic hace lo del doble clic (LDT-75). La
             bandera es de la tabla y no una directiva aquí: una directiva
             dentro de una etiqueta es lo que rompió la tabla en LDT-74. Con
             Mayús no abre: extiende el rango (LDT-135). --}}
        x-on:click="editaConUnClic && ! $event.shiftKey && abrir(null, true)"
        {{-- Las teclas sobre la celda, editando o no: `alPulsarTecla()`. --}}
        x-on:keydown="alPulsarTecla($event)"
    @endif
    {{-- Como en una hoja de cálculo (LDT-92). La activa lleva un recuadro de
         borde a borde de la celda, con el acento del tema —el primary de
         Tailwind de respaldo, para la app que no tenga el token—, y con un
         error de validación, la esquina roja de «a corregir». Los dos son
         pseudoelementos sobre la celda, que es `relative`. --}}
    @class([
        'block min-h-5 outline-none',
        'data-activa:after:pointer-events-none data-activa:after:absolute data-activa:after:inset-0 data-activa:after:border-2 data-activa:after:border-[var(--ui-primary-500,var(--color-primary-500))] data-activa:after:bg-[color-mix(in_oklab,var(--ui-primary-500,var(--color-primary-500))_8%,transparent)]',
        'data-con-error:before:absolute data-con-error:before:right-0 data-con-error:before:top-0 data-con-error:before:size-2.5 data-con-error:before:bg-danger data-con-error:before:[clip-path:polygon(0_0,100%_0,100%_100%)]',
        // Sin modo hoja, el editor tapa el recuadro y dibuja su propio borde.
        'data-activa:after:z-[1] data-con-error:before:z-[11]' => ! $sheet,
        // En modo hoja (LDT-94) el recuadro va encima del editor y es el único
        // borde: sin relleno mientras se escribe, rojo con un error —dos
        // atributos, para ganarle al acento—, y la esquina encima de todo.
        'data-activa:after:z-[12] data-activa:focus-within:after:bg-transparent data-con-error:data-activa:after:border-danger data-con-error:before:z-[13]' => $sheet,
        'cursor-text' => $tipo !== 'checkbox',
    ])
>
    {{-- Mientras se edita, lo que se veía sigue ocupando su sitio, invisible:
         el editor va encima, y la fila no cambia de alto (LDT-76). --}}
    <div x-bind:class="editando && 'invisible'" @class(['truncate' => $multilinea])>
        @if ($casillaPropia)
            {{-- La casilla de la vista (LDT-98), por encima de `@cell`: el
                 editor es lo que se ve. Fuera de un `x-if`, porque no hay
                 modo de edición que esperar; su `x-model="borrador"` es el
                 de esta celda.

                 Con `wire:ignore`: el servidor pinta el contenedor vacío, y
                 cada repintado de la tabla —guardar otra celda, revalidar el
                 lote— lo vaciaba sin volver a copiar el molde, porque la
                 celda conserva su elemento y `x-init` no se repite. Un valor
                 nuevo sí trae celda nueva, por su `wire:key`. --}}
            <div class="contents" wire:ignore x-init="copiarMolde($el)"></div>
        @elseif ($header['cell'] ?? false)
            {{ $$cell($row) }}
        @elseif ($tipo === 'checkbox')
            {{-- Fuera del recorrido de Tab: el foco es de la celda. Y no lo
                 toma al pulsarla, para que las flechas sigan moviendo la
                 celda activa después del clic. Se ve como la de selección
                 de la misma fila (LDT-98). --}}
            <input type="checkbox" tabindex="-1"
                aria-label="{{ $header['label'] }}"
                x-model="borrador"
                x-bind:disabled="enviando"
                x-on:mousedown.prevent="$root.focus()"
                class="{{ $casilla }} cursor-pointer align-middle" />
        @else
            {{ $visible }}
        @endif
    </div>

    @if ($editorPropio)
        {{-- El editor de la vista (LDT-78), copiado del molde de la tabla.
             Alpine lo inicia al insertarlo, ya dentro del `x-data` de esta
             celda: por eso su `x-model="borrador"` es el de aquí. Guarda al
             irse el foco a otro sitio de la página —no a un hueco sin foco,
             que cortaría una elección a medias—, Tab guarda y avanza y Escape
             deshace; lo demás, Enter incluido, es del editor.

             La salida del foco y Tab se escuchan en `window` (LDT-85): un
             panel que el editor teletransporta al `body`, como el buscador
             de `<x-zygma-select>`, no está dentro de este div, y lo que sale
             de él no subía hasta aquí. `dentro()` lo cuenta como de la celda. --}}
        <template x-if="editando">
            <div data-editor-propio
                {{-- En modo hoja, sin margen: el editor de celda va de borde a borde. --}}
                @class(['absolute inset-0 z-10 flex items-center bg-panel', 'px-1' => ! $sheet])
                x-init="montar($el)"
                x-on:focusout.window="if (dentro($event.target) && $event.relatedTarget && ! dentro($event.relatedTarget)) confirmar()"
                x-on:keydown.tab.window="if (dentro($event.target)) { $event.preventDefault(); confirmar(llegarPorTab($root, $event.shiftKey)) }"
                {{-- El Enter de un editor de celda, como el selector predictivo
                     (LDT-93): decide, y un tick después, con `borrador` ya
                     puesto, avisa. Guarda y baja, como el Enter del campo de
                     texto. Sólo este evento (LDT-96): mientras zygma-ui
                     conserve el alias `zygma-combobox-enter`, oír los dos
                     guardaría dos veces. --}}
                x-on:zygma-cell-enter="alPulsarEnter($event)"
                {{-- El «Guardar» del panel grande de un editor de textos largos
                     (LDT-111): como Enter, pero se queda en la celda. --}}
                x-on:zygma-cell-save="confirmar()"
                {{-- Lo que el editor no entiende —una fecha mal escrita, al
                     pulsar Enter— lo dice él, y aquí sale como aviso, no como
                     error: es una pista para escribirlo bien, no un rechazo
                     del servidor. La celda sigue editando, y guardar o
                     cancelar lo borran (LDT-132, DUI-66). --}}
                x-on:zygma-cell-invalid="aviso = $event.detail.message"
                {{-- Lo que no entra se avisa también con un editor propio
                     (LDT-89, LDT-111). Sus teclas pasan en un área que puede ir
                     teletransportada, así que se escuchan en `window`, como Tab. --}}
                @if ($limitado)
                    x-on:keydown.window="if (dentro($event.target)) alTeclear($event)"
                    x-on:paste.window="if (dentro($event.target)) alPegar($event)"
                    x-on:input.window="if (dentro($event.target) && $event.inputType?.startsWith('delete')) aviso = null"
                @endif
                {{-- El Escape que deshace una composición del IME en un campo
                     del editor es del IME, como en el campo del motor (LDT-128). --}}
                x-on:keydown.escape.stop="if (! $event.isComposing && $event.keyCode !== 229) { $event.preventDefault(); cancelar() }"></div>
        </template>
    @elseif ($tipo === 'select')
        <template x-if="editando">
            {{-- La primera, deshabilitada, es la de un valor vacío: sin ella el
                 navegador enseñaría elegida la primera opción sin que nadie la
                 eligiera, y elegirla de verdad no dispararía `change`. --}}
            <select
                x-ref="entrada"
                x-model="borrador"
                aria-label="{{ $header['label'] }}"
                x-bind:aria-invalid="error ? 'true' : null"
                x-bind:aria-describedby="error ? $id('zygma-table-error') : null"
                x-bind:disabled="enviando"
                x-on:keydown="if (! ['Enter', 'Tab', 'Escape'].includes($event.key)) porTeclado = true"
                x-on:change="porTeclado ? (porTeclado = false) : confirmar()"
                x-on:keydown.enter.prevent.stop="alPulsarEnter($event)"
                x-on:keydown.tab.prevent.stop="confirmar(llegarPorTab($root, $event.shiftKey))"
                x-on:keydown.escape.prevent.stop="cancelar()"
                x-on:blur="confirmar()"
                {{-- 16px debajo de sm: con menos, Safari de iOS amplía la página
                     al enfocar el campo y no la devuelve (LDT-119, como DUI-48). --}}
                @if ($sheet)
                    class="absolute inset-0 z-10 size-full min-w-0 border-0 px-4 text-base sm:text-sm text-content outline-none"
                    x-bind:class="error ? 'bg-[color-mix(in_oklab,var(--ui-danger)_7%,var(--ui-panel))]' : 'bg-panel'"
                @else
                    class="absolute inset-0 z-10 size-full min-w-0 border-2 px-[14px] text-base sm:text-sm text-content focus:outline-none"
                    x-bind:class="error ? 'border-danger bg-[color-mix(in_oklab,var(--ui-danger)_7%,var(--ui-panel))]' : 'border-[var(--ui-primary-500,var(--color-primary-500))] bg-panel'"
                @endif
            >
                <option value="" disabled>—</option>
                <template x-for="[clave, rotulo] in pares()" x-bind:key="clave">
                    <option x-bind:value="clave" x-text="rotulo" x-bind:selected="clave === borrador"></option>
                </template>
            </select>
        </template>
    @elseif ($tipo !== 'checkbox')
        <template x-if="editando">
            <input
                x-ref="entrada"
                x-model="borrador"
                type="{{ $tipo === 'date' ? 'date' : 'text' }}"
                @if ($limites['inputmode']) inputmode="{{ $limites['inputmode'] }}" @endif
                @if ($limites['maxlength']) maxlength="{{ $limites['maxlength'] }}" @endif
                @if ($limitado)
                    x-on:keydown="alTeclear($event)"
                    x-on:paste="alPegar($event)"
                    {{-- Borrar se lleva el aviso: ya cabe otra vez. --}}
                    x-on:input="if ($event.inputType?.startsWith('delete')) aviso = null"
                @endif
                {{-- Abre vacío, con la máscara que se ve de pista. --}}
                @if ($reemplaza) x-bind:placeholder="$root.firstElementChild.textContent.trim()" @endif
                aria-label="{{ $header['label'] }}"
                x-bind:aria-invalid="error ? 'true' : null"
                {{-- Inválido dice que algo va mal; el aviso, qué (LDT-129). --}}
                x-bind:aria-describedby="error ? $id('zygma-table-error') : null"
                x-bind:disabled="enviando"
                {{-- Ninguna de las tres sube a la celda (LDT-73). Sin cambios,
                     confirmar cierra en el acto, y el mismo Enter llegaba a la
                     celda ya cerrada, que lo leía como «abre el editor».

                     El Enter y el Escape que cierran una composición del IME
                     —japonés, chino, una tecla muerta en macOS— son del IME:
                     guardaban o deshacían la celda a media palabra (LDT-128).
                     Safari no marca `isComposing`, pero da el código 229. --}}
                x-on:keydown.enter.stop="if (! $event.isComposing && $event.keyCode !== 229) { $event.preventDefault(); alPulsarEnter($event) }"
                x-on:keydown.tab.prevent.stop="confirmar(llegarPorTab($root, $event.shiftKey))"
                x-on:keydown.escape.stop="if (! $event.isComposing && $event.keyCode !== 229) { $event.preventDefault(); cancelar() }"
                x-on:blur="confirmar()"
                @class([
                    // De borde a borde de la celda, como en una hoja de cálculo
                    // (LDT-76). 14px de relleno más 2 de borde son los 16 de la
                    // celda: al abrir, el texto no salta (LDT-92). La letra, a
                    // 16px debajo de sm, como el select de arriba (LDT-119).
                    'absolute inset-0 z-10 size-full min-w-0 border-2 px-[14px] text-base sm:text-sm text-content focus:outline-none' => ! $sheet,
                    // En modo hoja, sin borde: el texto, a los 16px de la celda (LDT-94).
                    'absolute inset-0 z-10 size-full min-w-0 border-0 px-4 text-base sm:text-sm text-content outline-none' => $sheet,
                    'text-right' => ($header['align'] ?? 'left') === 'right',
                ])
                @if ($sheet)
                    x-bind:class="error ? 'bg-[color-mix(in_oklab,var(--ui-danger)_7%,var(--ui-panel))]' : 'bg-panel'"
                @else
                    x-bind:class="error ? 'border-danger bg-[color-mix(in_oklab,var(--ui-danger)_7%,var(--ui-panel))]' : 'border-[var(--ui-primary-500,var(--color-primary-500))] bg-panel'"
                @endif
            />
        </template>
    @endif

    {{-- Debajo de la celda y flotando: dentro, el editor lo taparía. Crece
         hacia donde crece el dato, para no salirse de la tabla por la
         derecha en las columnas alineadas a ese lado. Va encima cuando
         algo crece hacia abajo y lo taparía: ver `$arriba`. --}}
    <p x-show="error" x-text="error" x-cloak role="alert" x-bind:id="$id('zygma-table-error')" @class([
        'absolute z-20 w-max max-w-72 border border-danger bg-panel px-2 py-1 text-xs text-danger',
        $arriba ? 'bottom-full' : 'top-full',
        'rounded shadow-sm '.($arriba ? 'mb-0.5' : 'mt-0.5') => ! $sheet,
        ($header['align'] ?? 'left') === 'right' ? 'right-0' : 'left-0',
    ])></p>

    {{-- El aviso de lo que no entró (LDT-89), en el mismo sitio y con el tono
         de una pista: no es un error, y si llega uno lo tapa. En cualquier
         celda y no sólo en las que limitan lo que se escribe: también dice
         las filas de un bloque pegado que no cupieron (LDT-118). --}}
    <p x-show="aviso && ! error" x-text="aviso" x-cloak role="status" @class([
        'absolute z-20 w-max max-w-72 border border-line-strong bg-panel px-2 py-1 text-xs text-content-muted',
        $arriba ? 'bottom-full' : 'top-full',
        'rounded shadow-sm '.($arriba ? 'mb-0.5' : 'mt-0.5') => ! $sheet,
        ($header['align'] ?? 'left') === 'right' ? 'right-0' : 'left-0',
    ])></p>
</div>
