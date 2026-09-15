{{--
    La tabla. Blade y Livewire, nada más.

    Pinta la ESTRUCTURA —cabeceras, filas, el clic que ordena, el estado
    vacío— y nada de la presentación de una celda. Esa distinción es la que
    separa esto de rappasoft: allí el paquete traía 17 tipos de columna para
    cubrir cada variación de aspecto; aquí cada celda se sobrescribe con
    `@cell('indice', $row)` en la propia vista, y sin sobrescribir se imprime
    `data_get($row, $indice)`.

    Contrato con el componente Livewire:
      :headers  lo que devuelve `headers()` — ['index', 'label', 'sortable', 'cell', 'width', 'align', 'hidden']
      :rows     el paginador
      :sort     la propiedad pública `$sort` — lista de ['column', 'direction']
      :summary  lo que devuelve `summarize()` — índice de columna => total

    Ordenar llama a `sortBy()`, que valida el índice contra `columns()` y contra
    `sortable()`. Hasta LDT-11 escribía `$sort` con un `$set` y ese método no
    hacía falta; con la cadena de varios criterios, hacerlo desde la vista
    obligaba a repetir ahí la validación. `$sort` sigue siendo pública y llega
    del navegador, así que `applySort()` valida igual.
--}}
@props([
    'headers',
    'rows',
    'sort' => [],
    'striped' => false,
    'summary' => [],
    // `selectable`: pinta la columna de casillas. La enciende el componente que
    // use `HasSelection`; el motor sólo dibuja (LDT-4).
    'selectable' => false,
    'selected' => [],
    'selectingAll' => false,
    // La fila fijada, si la hay (LDT-27). Va en su propia banda y NO en el
    // cuerpo: así sobrevive a filtros, búsqueda y paginación sin que el cuerpo
    // deje de ser exactamente lo que cumple lo que se pidió.
    'pinnedRow' => null,
    // El agrupamiento, si lo hay: la columna que devuelve `activeGroup()` y el
    // mapa de totales de `groupCounts()`. El motor no decide agrupar ni ordena
    // por la clave —eso es de `applyGroup()`—: solo detecta que la clave cambió
    // respecto a la fila anterior y abre un grupo (LDT-44).
    'group' => null,
    'groupCounts' => [],
    // Cómo se comporta la tabla cuando su contenedor es estrecho (LDT-45):
    //
    //   'scroll'  se desplaza en horizontal con la primera columna fijada. Es
    //             lo que W3C ilustra como conforme —una tabla de datos está
    //             exenta de 1.4.10 Reflow— y lo único que conserva la
    //             comparación entre filas.
    //   'cards'   cada fila se apila como una ficha. Se lee sola y no se
    //             compara con las de al lado, que es su contra documentado.
    //
    // Se elige por TAREA y no por ancho: comparar filas pide 'scroll';
    // consultar un registro pide 'cards'.
    'mobile' => 'scroll',
])

@php
    // El aspecto de las casillas, en un sitio y no en dos: la de la cabecera y
    // la de la fila tienen que ser la misma cosa, y separadas se despegan al
    // primer retoque.
    //
    // `form-checkbox` no es decorativa (LDT-22): el plugin de formularios corre
    // en `strategy: 'class'`, así que sin ella la casilla es el widget nativo
    // del navegador —`appearance: auto`, sin borde— y las clases de color no
    // pintan nada. Con ella entra el reset, y encima van los tokens de la casa.
    //
    // El borde es `content-subtle` y no `line`: el filete de la app contra el
    // fondo de la casilla da 1.29:1, o sea una casilla vacía invisible. Así son
    // 3.92:1 en oscuro y 4.76:1 en claro, por encima del 3:1 que un borde de
    // control necesita para verse. `bg-panel` sustituye el blanco fijo del
    // plugin, que en oscuro era un cuadro brillante en cada fila.
    $casilla = 'form-checkbox size-4 rounded border-content-subtle bg-panel text-primary-500 '
        .'checked:border-primary-500 indeterminate:border-primary-500 hover:border-primary-400 '
        .'focus:ring-2 focus:ring-primary-500/40 focus:ring-offset-0';
@endphp

@php
    /**
     * El estilo de una columna fijada.
     *
     * `sticky` con el desplazamiento que calculó el motor. El fondo es
     * obligatorio: sin él se ve por debajo lo que pasa, y como la fila puede
     * venir rayada o seleccionada, se hereda en vez de fijarse — de ahí que la
     * celda no pinte color y lo tome del `<tr>`.
     *
     * El filete del borde derecho marca dónde acaba lo quieto y empieza lo que
     * se mueve. Sin él, el contenido pasa por debajo sin que se entienda que
     * son dos planos.
     */
    $hayFijadas = false;
    foreach ($headers as $h) {
        if (! ($h['hidden'] ?? false) && ($h['pinned'] ?? false)) {
            $hayFijadas = true;

            break;
        }
    }

    /**
     * Los planos, y por qué están escalonados así.
     *
     * Una celda fijada se pega por la izquierda; la cabecera de la piel a
     * sangre se pega por arriba. Donde se cruzan hay que decidir quién tapa a
     * quién, y **la cabecera tapa siempre al cuerpo**: si no, al desplazarse
     * hacia abajo las celdas fijadas de las primeras filas suben por encima de
     * sus propios títulos y la fila de cabecera acaba enseñando un SKU.
     *
     * No es hipotético: pasó. La cabecera fija de `.zygma-table-full` valía 1 y
     * las celdas fijadas 5, así que el cuerpo ganaba. Se veía sólo al
     * desplazarse y sólo en las dos pieles con cabecera fija.
     *
     *   2  celda fijada del cuerpo
     *   3  su casilla de selección
     *   4  la banda de la fila fijada, pegada bajo la cabecera (LDT-29)
     *   5  sus columnas fijadas — se pega por arriba y por la izquierda
     *   6  cabecera normal, pegada arriba  (lo ponen los CSS de cada piel)
     *   7  cabecera de una columna fijada — se pega por los dos lados
     *   8  su casilla de selección
     *  10  el pie de totales, que tapa a todos al llegar abajo
     */
    $fijadaSeleccion = function (int $plano = 3) use ($hayFijadas): string {
        return $hayFijadas
            ? 'position: sticky; left: 0; z-index: '.$plano.'; background-color: inherit;'
            : '';
    };

    // El desplazamiento que da el motor cuenta las columnas declaradas. La de
    // selección no lo es —la pinta esta vista según `selectable`—, así que su
    // ancho se suma aquí: es el único sitio que sabe si existe.
    $origen = $selectable ? '3rem' : null;


    $fijada = function (array $header, int $plano = 2) use ($origen): string {
        if (! ($header['pinned'] ?? false)) {
            return '';
        }

        $desplazamiento = $header['offset'] ?? '0px';

        if ($origen !== null) {
            $desplazamiento = $desplazamiento === '0px'
                ? $origen
                : 'calc('.$origen.' + '.$desplazamiento.')';
        }

        // La sombra sólo en la última fijada, y hacia fuera: marca dónde acaba
        // lo quieto. Va con desplazamiento y desenfoque, no como halo plano.
        $corte = ($header['pinnedEdge'] ?? false)
            ? ' box-shadow: 6px 0 8px -6px rgb(0 0 0 / 0.25);'
            : '';

        return sprintf(
            'position: sticky; left: %s; z-index: %d; background-color: inherit;%s',
            $desplazamiento,
            $plano,
            $corte,
        );
    };
@endphp

@php
    // Basta con que una columna declare `->width()` para que la tabla pase a
    // `table-layout: fixed`. Es lo que mantiene las columnas quietas al paginar
    // y al filtrar: en `auto`, el navegador mide las filas visibles y cada
    // página acaba con anchos distintos. Se activa sólo si alguien lo pide, así
    // que una tabla sin anchos se comporta exactamente como antes.
    $fixed = false;

    foreach ($headers as $header) {
        if (! empty($header['width'])) {
            $fixed = true;

            break;
        }
    }

    // Redimensionar exige `fixed`: en `auto` el navegador reparte a su criterio
    // y el ancho que se suelta dura hasta el siguiente render (LDT-17).
    // Qué ajustes ofrece la tabla (LDT-36). Se pregunta al componente, pero sin
    // exigirlo: `<x-zygma-table>` también se pinta suelto en los tests unitarios,
    // donde no hay `$this`, y ahí lo correcto es comportarse como siempre.
    $permite = fn (string $ajuste): bool => isset($this) && method_exists($this, 'allowsViewSetting')
        ? $this->allowsViewSetting($ajuste)
        : true;

    // Redimensionar exige `fixed`, y además que la tabla lo ofrezca.
    $redimensionable = $fixed && $permite('resize');

    // El total declarado tiene que llegar. `summarize()` se llama desde
    // `render()`, y olvidarlo dejaba la fila sin pintar sin decir nada: las
    // columnas prometían un total que no aparecía nunca. Es el mismo silencio
    // que LDT-9 quitó de las celdas, resuelto igual.
    $conTotal = [];

    foreach ($headers as $header) {
        if ($header['summary'] ?? false) {
            $conTotal[] = $header['index'];
        }
    }

    if ($conTotal !== [] && $summary === []) {
        throw new LogicException(
            'Las columnas «'.implode('», «', $conTotal).'» declaran ->summarize() y la tabla no recibió :summary. '
            .'Falta pasarlo desde render(): $summary = $this->summarize($query); antes de paginar.'
        );
    }

    // Una columna oculta sigue declarada: se valida contra la lista completa
    // —por eso su bloque `@cell` no queda huérfano— pero no se dibuja (LDT-15).
    $visibles = array_values(array_filter($headers, fn (array $header): bool => ! ($header['hidden'] ?? false)));
    // Qué columna identifica una fila: la primera visible que no sea la de
    // acciones. Es la que encabeza la ficha y la que se fija al desplazarse.
    // Sale del orden declarado y no de una prop porque quien ordena las
    // columnas ya decidió cuál va primero (LDT-45).
    $identidad = null;

    foreach ($visibles as $header) {
        if (($header['index'] ?? null) !== 'action') {
            $identidad = $header['index'];
            break;
        }
    }

    // LDT-9: `columns()` es la fuente de la verdad, y aquí se hace cumplir en
    // las dos direcciones. Antes, quitar la columna del componente o quitar el
    // bloque `@cell` de la vista daban el mismo silencio —una celda que no se
    // pinta, sin aviso—, así que ninguna de las dos listas mandaba sobre la
    // otra. Es la misma decisión que ya había tomado `Filter`, donde faltar
    // `->using()` revienta a propósito.
    //
    // Los slots llegan como variables `$cell_{index}` porque `@cell` compila a
    // `$__env->slot(…)`; por eso el inventario sale de `get_defined_vars()`.
    $declaradas = [];

    foreach ($headers as $header) {
        if ($header['cell'] ?? false) {
            $declaradas['cell_' . str_replace('.', '_', $header['index'])] = $header['index'];
        }
    }

    $pintadas = array_filter(
        array_keys(get_defined_vars()),
        fn (string $variable): bool => str_starts_with($variable, 'cell_'),
    );

    if ($faltan = array_diff_key($declaradas, array_flip($pintadas))) {
        throw new LogicException(
            'La columna «' . reset($faltan) . "» declara ->cell() y la vista no trae su bloque @cell('" . reset($faltan) . "', \$row)."
        );
    }

    if ($sobran = array_diff($pintadas, array_keys($declaradas))) {
        throw new LogicException(
            'El bloque @cell «' . substr((string) reset($sobran), 5) . '» no corresponde a ninguna columna declarada con ->cell(): ' .
            ($declaradas === [] ? 'la tabla no declara ninguna.' : 'las que hay son ' . implode(', ', $declaradas) . '.')
        );
    }
@endphp

{{-- `--zygma-table-cabecera` es el alto real del `<thead>`, y existe porque la
     banda de la fila fijada tiene que pegarse justo debajo de ella (LDT-29).
     Ese alto no es una constante: cambia con la densidad de cada piel y cuando
     un título envuelve al estrechar la ventana, así que se mide aquí y se
     re-mide con un `ResizeObserver` en vez de escribirlo en el CSS.

     Lo publica el motor y no cada piel porque el dato es suyo —sabe dónde está
     su cabecera—; qué se hace con él es cosa del CSS de cada una, y las que no
     desplazan por dentro simplemente lo ignoran. --}}
{{-- `tabindex` y `role` no son decorativos: un contenedor que se desplaza y no
     entra en el orden de tabulación no se puede recorrer con el teclado. La
     exención de 1.4.10 que tiene una tabla de datos NO exime de 2.1.1, y ésta
     es la omisión que convierte la solución que W3C ilustra como conforme en
     un incumplimiento (regla ACT 0ssw9k). --}}
{{-- El envoltorio existe solo para ser el CONTENEDOR de las container
     queries. Una container query no puede estilar a su propio contenedor —solo
     a sus descendientes—, así que con `container-type` puesto en la caja del
     scroll, ninguna regla podía tocar esa caja: la piel de fichas no lograba
     soltarle la altura fija y quedaba una zona de scroll dentro del scroll de
     la página (LDT-45). --}}
<div class="zygma-table-caja">
<div class="zygma-table-scroll overflow-x-auto rounded-lg border border-line"
    tabindex="0"
    role="region"
    aria-label="{{ __('zygma-tables::table.region') }}"
    data-movil="{{ $mobile }}"
    x-data
    {{-- El ancho de la columna de acciones llega por aquí (LDT-52).
         `<x-ui.table.actions>` lo mide al abrirse —depende de cuántas acciones
         pinta, y eso lo deciden los permisos de quien mira— y lo anuncia con un
         evento que burbuja. **Ésta es la puerta**, y es el único contrato: el
         cromo es publicable y no debe alcanzar el DOM del motor por su cuenta.

         La variable se escribe en esta caja y no en el `<table>`: las custom
         properties heredan, así que llega igual al `<th>` que la lee como ancho
         y al `left` de las columnas fijadas, y de paso el nodo que la lleva es
         el mismo que el motor ya publica como suyo. --}}
    @zygma-table-acciones="
        $event.detail.ancho === null
            ? $el.style.removeProperty('--zygma-table-acciones')
            : $el.style.setProperty('--zygma-table-acciones', $event.detail.ancho + 'px')
    "
    x-init="
        const cabecera = $el.querySelector('thead');
        if (cabecera) {
            const medir = () => $el.style.setProperty('--zygma-table-cabecera', cabecera.offsetHeight + 'px');
            medir();
            new ResizeObserver(medir).observe(cabecera);
        }

        @if (config('app.debug'))
            /*
             * El aviso de presupuesto de anchos (LDT-41).
             *
             * `table-layout: fixed` hace lo que promete, así que esto no es un
             * fallo del motor: es que el consumidor declaró más ancho del que
             * tiene. Lo que no tiene es forma de enterarse — el síntoma es MUDO,
             * porque la columna elástica no desaparece, se estrecha. Se queda en
             * 18px con el texto montado encima del de al lado y la tabla sigue
             * pintándose como si nada.
             *
             * Mide el ancho RESUELTO y no la suma de lo declarado, que es la
             * corrección que lo hace útil. El caso real eran cuatro columnas de
             * 8rem donde ninguna era el problema por separado: lo que falló fue
             * que el contenedor medía menos de lo que su autor suponía, y una
             * suma de `rem` no ve eso. Por eso vive aquí, en el navegador, y no
             * en PHP.
             *
             * Sólo con `APP_DEBUG`: es una nota para quien monta la tabla, no
             * para quien la usa.
             */
            const suelo = 64;
            /* Se avisa UNA vez por columna mientras siga apretada, no en cada
               píxel del arrastre: el `ResizeObserver` dispara decenas de veces
               al estrechar la ventana, y una consola con cuarenta líneas
               iguales es una consola que se ignora. Vuelve a avisar si la
               columna se recupera y cae otra vez. */
            const avisadas = new WeakSet();
            const vigilar = () => {
                $el.querySelectorAll('thead th[data-elastica]').forEach((columna) => {
                    /* `offsetParent` y no `ancho > 0` para saltarse las
                       columnas ocultas: una aplastada del todo mide CERO, que
                       es el peor caso y el que más falta hace avisar. Con la
                       comparación de ancho se excluía justo ése. */
                    if (columna.offsetParent === null) {
                        return;
                    }

                    const ancho = Math.round(columna.getBoundingClientRect().width);

                    if (ancho >= suelo) {
                        avisadas.delete(columna);

                        return;
                    }

                    if (avisadas.has(columna)) {
                        return;
                    }

                    avisadas.add(columna);
                    console.warn(
                        `[zygma-tables] La columna «${columna.textContent.trim()}» se quedó en ${ancho}px. `
                        + `Es la elástica —no declara ancho— y los declarados se pasan del contenedor: `
                        + `baja alguno o quita una columna.`
                    );
                });
            };
            /* Tras el primer pintado, y en cada cambio de tamaño: el
               presupuesto se agota al estrechar, no al cargar. */
            requestAnimationFrame(vigilar);
            new ResizeObserver(vigilar).observe($el);
        @endif
    ">
    <table @class(['w-full border-collapse text-sm', 'table-fixed' => $fixed])>

        <thead class="bg-panel-alt text-left">
            {{-- El fondo va en el `<tr>` y no sólo en el `<thead>`: las celdas
                 fijadas lo heredan de su fila directa, y sin él se
                 transparentan dejando pasar por debajo las que se desplazan. --}}
            {{-- El arrastre para reordenar vive aquí y no en cada `<th>`
                 porque las dos cosas que necesita saber —qué columna va en el
                 aire y sobre cuál está— las tienen que leer todas las celdas a
                 la vez: la que se arrastra para apagarse, y la de debajo del
                 cursor para pintar dónde va a caer (LDT-26). --}}
            <tr class="bg-panel-alt" x-data="{ arrastrada: null, encima: null }">
                @if ($selectable)
                    @php
                        $clavesPagina = collect($rows->items())->map(fn ($row): string => (string) $row->getKey())->all();
                        $marcadas = $clavesPagina !== [] && array_diff($clavesPagina, $selected) === [];
                        $parcial = ! $marcadas && ! $selectingAll && array_intersect($clavesPagina, $selected) !== [];
                    @endphp
                    <th scope="col" style="{{ $fijadaSeleccion(8) }}" class="w-12 px-4 py-3">
                        {{-- El `wire:key` cambia con el estado para que Livewire
                             reponga la casilla en lugar de reutilizarla:
                             `indeterminate` es una propiedad del elemento, no un
                             atributo, y sin esto el guion se quedaba pegado
                             después de seleccionarlo todo. --}}
                        <input
                            type="checkbox"
                            wire:key="select-page-{{ $marcadas || $selectingAll ? 'all' : ($parcial ? 'some' : 'none') }}"
                            @checked($marcadas || $selectingAll)
                            @if ($parcial)
                                {{-- Ni marcada ni vacía, que es lo que dice «hay
                                     algo de esta página seleccionado». --}}
                                x-init="$el.indeterminate = true"
                            @endif
                            wire:click="togglePageSelection({{ \Illuminate\Support\Js::from($clavesPagina) }})"
                            aria-label="{{ __('zygma-tables::table.select_page') }}"
                            class="{{ $casilla }} cursor-pointer"
                        />
                    </th>
                @endif

                {{-- El contador cuenta lo mismo que cuenta `moveColumn()` en el
                     servidor: columnas visibles menos la de acciones. Si las dos
                     cuentas se separan, arrastrar deja la columna un puesto
                     corrido y nada avisa. --}}
                @php $posicionMovible = 0; @endphp

                @foreach ($visibles as $header)
                    @php
                        // Por dónde ordena esta columna lo reparte `headers()`
                        // desde la cadena que la consulta aplica de verdad, no
                        // desde `$sort` en crudo: numerar aquí por la lista sin
                        // validar anunciaba prioridades que la consulta no tenía.
                        $direccionActual = $header['sortDirection'] ?? null;
                        $prioridad = $header['sortPriority'] ?? null;
                        $sorted = $direccionActual !== null;

                        $movible = $header['index'] !== 'action' && $permite('move');
                        $posicion = $movible ? $posicionMovible++ : null;
                    @endphp
                    @php $alineacion = 'text-'.($header['align'] ?? 'left'); @endphp
                    {{-- La columna de acciones mide lo que diga la variable, que
                         el chrome de la app sube al abrir una fila. En reposo
                         vale lo que declara `width()`, que es el hueco del
                         interruptor y nada más; al abrir crece y desplaza los
                         datos a la derecha.

                         Animar `width` provoca recálculo de layout en cada
                         fotograma, y aquí se acepta a sabiendas: el efecto es
                         justamente mover las columnas, y eso no se puede hacer
                         con `transform`. Lo que abarata la cuenta es que la
                         tabla ya está en `table-layout: fixed` —el ancho no
                         depende del contenido de las celdas— y que sólo hay una
                         fila abierta cada vez. Si alguna vez se nota, la salida
                         no es otra transición sino no animarlo. --}}
                    <th scope="col"
                        @if ($header['pinned'] ?? false) data-pinned="true" @endif
                        {{-- El orden sale al DOM porque dentro no queda rastro
                             legible: el icono de la flecha se pinta como un
                             `path`, sin el nombre del icono, así que ni un test
                             ni el humo pueden preguntarle hacia dónde apunta. --}}
                        @if ($sorted)
                            data-sort="{{ $direccionActual }}"
                            @if ($prioridad !== null) data-sort-priority="{{ $prioridad }}" @endif
                        @endif
                        @if ($header['index'] === 'action')
                            style="width: var(--zygma-table-acciones, {{ $header['width'] ?: '6.5rem' }}); transition: width 300ms cubic-bezier(0.16, 1, 0.3, 1); {{ $fijada($header, 7) }}"
                        @else
                            {{-- La que no declara ancho es la elástica: absorbe
                                 lo que sobra, y es la que se queda sin sitio
                                 cuando los anchos declarados suman más que el
                                 contenedor. Se marca para poder medirla. --}}
                            @if (empty($header['width'])) data-elastica @endif
                            style="{{ ! empty($header['width']) ? 'width: '.$header['width'].';' : '' }} {{ $fijada($header, 7) }}"
                        @endif
                        @if ($movible)
                            {{-- El índice sale al DOM porque el orden que hay en
                                 pantalla no se puede leer de otra cosa: el
                                 rótulo está traducido y el humo compara índices. --}}
                            data-columna="{{ $header['index'] }}"
                            {{-- Arrastrar es un gesto que sólo existe con ratón,
                                 así que la misma columna se mueve con
                                 `Alt+flechas`. El `keydown` va aquí y no en un
                                 elemento propio: los eventos de teclado burbujean,
                                 y el botón de orden y el chinche ya reciben foco,
                                 así que no hace falta añadir ni una parada de
                                 tabulador para que la combinación llegue.

                                 Con `alt` y no las flechas a secas porque el mango
                                 de redimensionar ya usa `←`/`→` sin modificador
                                 unas líneas más abajo: están en elementos
                                 distintos, pero dos efectos con la misma tecla
                                 dentro de la misma celda es justo la colisión que
                                 hay que evitar (LDT-26). --}}
                            aria-keyshortcuts="Alt+ArrowLeft Alt+ArrowRight"
                            @keydown.alt.arrow-left.prevent="$wire.moveColumn(@js($header['index']), -1)"
                            @keydown.alt.arrow-right.prevent="$wire.moveColumn(@js($header['index']), 1)"
                            @dragover.prevent="encima = {{ $posicion }}"
                            @dragleave="if (encima === {{ $posicion }}) encima = null"
                            {{-- El delta sale de restar posiciones, así que el
                                 servidor recibe el mismo «un puesto a la
                                 derecha» que le manda el teclado y no hay dos
                                 caminos que mantener. --}}
                            @drop.prevent="
                                if (arrastrada && arrastrada.posicion !== {{ $posicion }}) {
                                    $wire.moveColumn(arrastrada.index, {{ $posicion }} - arrastrada.posicion);
                                }
                                arrastrada = null;
                                encima = null;
                            "
                            {{-- La línea va en el borde por el que va a entrar,
                                 que lo decide de qué lado viene y no en qué
                                 mitad de la celda está el cursor: `moveColumn()`
                                 la deja siempre al otro lado del vecino, y una
                                 pista que a veces miente es peor que ninguna. --}}
                            {{-- Ternario y no `&&`: en JavaScript `false && '…'`
                                 vale `false`, y Alpine mete ese booleano en el
                                 atributo tal cual — el `<th>` salía con
                                 `class="… false"`. Con `''` no escribe nada. --}}
                            :class="[
                                arrastrada?.index === @js($header['index']) ? 'opacity-40' : '',
                                encima === {{ $posicion }} && arrastrada && arrastrada.posicion !== {{ $posicion }}
                                    ? (arrastrada.posicion < {{ $posicion }}
                                        ? 'shadow-[inset_-3px_0_0_0_var(--color-primary-500)]'
                                        : 'shadow-[inset_3px_0_0_0_var(--color-primary-500)]')
                                    : '',
                            ]"
                        @endif
                        {{-- El mismo relleno que su celda: con la cabecera en
                             `px-4` y el cuerpo en `px-2`, al `<th>` le quedaban
                             72px de los 104 de la columna y «Acciones» con
                             icono pide 78 — el rótulo se truncaba a «Accion…»
                             mientras los iconos de abajo iban holgados. --}}
                        {{-- El rótulo se separa del dato por PESO y por
                             espaciado, no sólo por color (LDT-39).

                             Antes la única diferencia entre una cabecera y una
                             celda era el tono: mismo tamaño, mismo peso, misma
                             caja. Eso se cae en dos sitios, y el segundo es el
                             que importa. Con un acento acromático —un gris sin
                             temperatura, que es una elección razonable para un
                             producto sobrio— el acento queda a 1.38:1 del texto
                             secundario: la luminosidad no separa nada y sólo lo
                             separaba el matiz. Y para quien no distingue ese
                             matiz, una jerarquía que vive entera en el tono
                             desaparece en TODAS las variantes, no sólo en la
                             gris.

                             `font-semibold` y `tracking-wide`: el peso se lee de
                             cerca y el espaciado cambia la silueta de la
                             palabra, que es lo que se reconoce sin leer. Ninguno
                             de los dos toca el tamaño ni la caja, así que no
                             mueve el reparto de anchos — el `tracking` cuesta un
                             1.5% sobre un rótulo de 14px, dentro del margen que
                             ya absorbe la columna. --}}
                        @class([
                            $alineacion, 'relative whitespace-nowrap py-3 font-semibold tracking-wide text-content-muted',
                            'px-2' => $header['index'] === 'action',
                            'px-4' => $header['index'] !== 'action',
                        ])
                    >
                    @php
                        // El chinche vive en la cabecera de su columna, que es
                        // donde el usuario está mirando cuando decide que no
                        // quiere perderla de vista. Sólo donde se puede fijar:
                        // sin ancho declarado el motor no sabe dónde acabaría.
                        $puedeFijarse = ! empty($header['width']) && $header['index'] !== 'action'
                            && $permite('pin');
                        $estaFijada = $header['pinned'] ?? false;
                    @endphp

                    {{-- Sin `flex-1` en el rótulo: con él, el chinche se iba al
                         borde derecho de la celda y quedaba más cerca del título
                         de la columna siguiente que del suyo. La alineación la
                         lleva este contenedor. --}}
                    {{-- Se agarra por el rótulo y no por el `<th>` entero: el
                         mango de redimensionar es hermano de este div, así que
                         arrastrar el borde no puede iniciar un movimiento de
                         columna. Los dos gestos quedan separados por el DOM y no
                         por comparar coordenadas, que es lo que hacía falta para
                         que no se acierte uno por casualidad (LDT-26). --}}
                    <div
                        @if ($movible)
                            draggable="true"
                            @dragstart="
                                arrastrada = { index: @js($header['index']), posicion: {{ $posicion }} };
                                $event.dataTransfer.effectAllowed = 'move';
                            "
                            @dragend="arrastrada = null; encima = null"
                        @endif
                        @class([
                            'group/cabecera flex items-center gap-1',
                            'cursor-grab active:cursor-grabbing' => $movible,
                            'justify-end' => ($header['align'] ?? 'left') === 'right',
                            'justify-center' => ($header['align'] ?? 'left') === 'center',
                        ])
                    >
                        @if ($header['sortable'] ?? false)
                            {{-- El `shiftKey` viaja como argumento y no como
                                 modificador `wire:click.shift`: así `sortBy()`
                                 tiene una sola puerta de entrada y la decisión
                                 de qué significa «añadir» vive entera en el
                                 trait, no repartida con la vista (LDT-11). --}}
                            <button
                                type="button"
                                x-on:click="$wire.sortBy(@js($header['index']), $event.shiftKey)"
                                title="{{ __('zygma-tables::table.sort_hint') }}"
                                class="inline-flex min-w-0 cursor-pointer items-center gap-1 transition-colors hover:text-content"
                            >
                                @if ($header['icon'] ?? null)
                                    @svg($header['icon'], 'size-3.5 shrink-0 opacity-70')
                                @endif
                                <span class="truncate">{{ $header['label'] }}</span>
                                @if ($sorted)
                                    @svg($direccionActual === 'asc' ? 'lucide-chevron-up' : 'lucide-chevron-down', 'size-3.5 shrink-0')

                                    {{-- El número sólo cuando hay cadena; con un
                                         criterio lo pone a `null` el motor. --}}
                                    @if ($prioridad !== null)
                                        <span class="sr-only">{{ __('zygma-tables::table.sort_priority', ['position' => $prioridad]) }}</span>
                                        <span aria-hidden="true"
                                            class="shrink-0 rounded bg-primary-500/15 px-1 text-[10px] font-semibold leading-4 text-primary-600 dark:text-primary-400">{{ $prioridad }}</span>
                                    @endif
                                @else
                                    @svg('lucide-chevrons-up-down', 'size-3.5 shrink-0 opacity-40')
                                @endif
                            </button>
                        @else
                            {{-- Una columna que no se ordena ni se puede fijar no
                                 tiene ningún hijo que reciba el foco, y sin foco
                                 dentro del `th` no llega el `Alt+flecha`. Sólo en
                                 ese caso se paga la parada de tabulador. --}}
                            {{-- El icono va fuera del `span` que recibe el foco:
                                 dentro, el anillo de foco lo rodearía a él
                                 también y se leería como si fuera pulsable. --}}
                            @if ($header['icon'] ?? null)
                                @svg($header['icon'], 'size-3.5 shrink-0 opacity-70')
                            @endif
                            <span
                                @if ($movible && ! $puedeFijarse) tabindex="0" @endif
                                class="min-w-0 truncate focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500"
                            >{{ $header['label'] }}</span>
                        @endif

                        {{-- Se ve al pasar por encima, o siempre si está fijada.
                             En reposo, una fila de chinches apagados compite con
                             los títulos, que es lo que se viene a leer aquí. --}}
                        @if ($puedeFijarse)
                            <button
                                type="button"
                                wire:click="togglePinnedColumn('{{ $header['index'] }}')"
                                x-tooltip="{{ $estaFijada ? __('zygma-tables::table.unpin') : __('zygma-tables::table.pin') }}"
                                aria-pressed="{{ $estaFijada ? 'true' : 'false' }}"
                                {{-- El rótulo del tooltip es de una palabra —al
                                     lado del título ya se sabe de qué columna
                                     habla—, pero quien navega con lector no ve
                                     ese contexto: ahí va el nombre entero. --}}
                                aria-label="{{ __($estaFijada ? 'table.unpin_column' : 'table.pin_column', ['column' => $header['label']]) }}"
                                @class([
                                    'flex size-5 shrink-0 cursor-pointer items-center justify-center rounded transition-all',
                                    'text-primary-600 dark:text-primary-400' => $estaFijada,
                                    'text-content-subtle opacity-0 hover:text-content group-hover/cabecera:opacity-100 focus-visible:opacity-100' => ! $estaFijada,
                                ])
                            >
                                {{-- Siempre `pin`, nunca `pin-off`: un chinche
                                     tachado en reposo se lee como «no fijada»,
                                     que es justo lo contrario. Lo que dice el
                                     estado es que esté encendido y visible
                                     siempre; lo que dice la acción, el rótulo. --}}
                                @svg('lucide-pin', 'size-3.5')
                            </button>
                        @endif
                    </div>
                        {{-- El mango de redimensionar. Vive dentro del `th` pero
                             fuera del botón de orden, y para el evento antes de
                             que llegue a él: un arrastre que además reordena la
                             tabla es peor que no poder redimensionar.

                             Mientras se arrastra, el ancho se escribe directo en
                             el `th` —el servidor sólo se entera al soltar—, que
                             es lo que hace que el movimiento siga al ratón.

                             Y **también en una variable CSS de la tabla**, que
                             es de donde las columnas fijadas sacan su
                             desplazamiento. Sin eso, el `left` de las fijadas de
                             la derecha se quedaba en el valor que calculó el
                             servidor y ésas seguían clavadas donde ya no les
                             tocaba: al ensanchar una fijada 120px, la siguiente
                             se solapaba 120px con ella hasta que soltabas. --}}
                        @if ($redimensionable && ($header['resizable'] ?? true) && ! $loop->last)
                            <span
                                x-data="{
                                    inicioX: 0,
                                    inicioAncho: 0,

                                    // El suelo, tal cual lo declaró el código y
                                    // sin convertir: lo resuelve el `max()` de
                                    // CSS, que es quien sabe cuánto es un `rem`.
                                    suelo: @js($header['minWidth'] ?? null),

                                    // El ancho, a la celda y a la variable. El
                                    // nombre lo da el servidor —`variableDeAncho()`—
                                    // para que los dos lados no puedan discrepar.
                                    aplicar(ancho) {
                                        const celda = $el.closest('th');
                                        celda.style.width = this.suelo
                                            ? `max(${this.suelo}, ${ancho}px)`
                                            : ancho + 'px';

                                        // A la variable va lo que la celda mide,
                                        // no lo que se pidió: por debajo del suelo
                                        // el `max()` devuelve el declarado, y una
                                        // variable con el valor pedido desplazaría
                                        // de menos a las fijadas de su derecha.
                                        $el.closest('table')?.style.setProperty(
                                            @js($this->variableDeAncho($header['index'])), celda.offsetWidth + 'px');
                                    },

                                    agarrar(evento) {
                                        const celda = $el.closest('th');
                                        this.inicioX = evento.clientX;
                                        this.inicioAncho = celda.offsetWidth;

                                        const mover = (e) => {
                                            this.aplicar(Math.max(60, Math.min(800,
                                                this.inicioAncho + (e.clientX - this.inicioX))));
                                        };

                                        const soltar = () => {
                                            window.removeEventListener('mousemove', mover);
                                            window.removeEventListener('mouseup', soltar);
                                            document.body.style.userSelect = '';
                                            // `offsetWidth` y no `style.width`:
                                            // con el suelo puesto el style dice
                                            // `max(9rem, 60px)`, y de ahí un
                                            // `parseInt` saca un 9.
                                            $wire.setColumnWidth(@js($header['index']), celda.offsetWidth);
                                        };

                                        document.body.style.userSelect = 'none';
                                        window.addEventListener('mousemove', mover);
                                        window.addEventListener('mouseup', soltar);
                                    },

                                    conTeclado(paso) {
                                        const celda = $el.closest('th');
                                        this.aplicar(Math.max(60, Math.min(800, celda.offsetWidth + paso)));
                                        // Después de aplicar, porque el suelo
                                        // puede haber recortado el paso.
                                        $wire.setColumnWidth(@js($header['index']), celda.offsetWidth);
                                    },
                                }"
                                @mousedown.prevent.stop="agarrar($event)"
                                @click.stop
                                {{-- Con `alt` no es asunto suyo: esa combinación
                                     mueve la columna, y sin este corte el mismo
                                     golpe de tecla la estrecharía a la vez. --}}
                                @keydown.arrow-left.prevent="$event.altKey || conTeclado(-16)"
                                @keydown.arrow-right.prevent="$event.altKey || conTeclado(16)"
                                role="separator"
                                aria-orientation="vertical"
                                aria-label="{{ __('zygma-tables::table.resize', ['column' => $header['label']]) }}"
                                tabindex="0"
                                class="absolute inset-y-0 right-0 z-10 w-1.5 cursor-col-resize bg-transparent transition-colors hover:bg-primary-400/60 focus-visible:bg-primary-400/60 focus-visible:outline-none"
                            ></span>
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>

        {{-- La banda de la fila fijada, entre la cabecera y el cuerpo. Es un
             `<tbody>` aparte y no la primera fila del otro para que se lea como
             lo que es: algo que está fuera del resultado, no la fila que salió
             primera. --}}
        @if ($pinnedRow)
            <tbody data-banda>
                @include('zygma-tables::components.zygma-table.fila', ['row' => $pinnedRow, 'destacada' => true, 'identidad' => $identidad])
            </tbody>
        @endif

        <tbody>
            @php $grupoAnterior = null; @endphp
            @forelse ($rows as $index => $row)
                {{-- El encabezado de grupo va en el MISMO `tbody` y como una fila
                     más: así la tabla sigue siendo una sola —mismas columnas,
                     mismos anchos, mismas celdas fijadas, misma cabecera
                     pegajosa— en vez de una tabla por grupo.

                     Si el grupo continúa en la página siguiente su encabezado se
                     repite, y el total sigue siendo el del grupo entero porque
                     sale de `groupCounts()` y no de contar lo que hay a la
                     vista. --}}
                @if ($group)
                    @php $claveGrupo = data_get($row, $group->groupKey()); @endphp
                    @if ($grupoAnterior === null || $claveGrupo !== $grupoAnterior)
                        @include('zygma-tables::components.zygma-table.grupo')
                        @php $grupoAnterior = $claveGrupo; @endphp
                    @endif
                @endif

                {{-- La fila lleva fondo siempre, y no sólo cuando está rayada: las
                     celdas fijadas lo heredan —`background-color: inherit`— y
                     sin él se transparentan, dejando ver por debajo lo que pasa
                     al desplazarse. --}}
                @include('zygma-tables::components.zygma-table.fila', ['identidad' => $identidad])
            @empty
                <tr>
                    <td colspan="{{ count($visibles) + ($selectable ? 1 : 0) }}" class="px-4 py-10 text-center text-content-muted">
                        {{ $empty ?? __('zygma-tables::table.empty') }}
                    </td>
                </tr>
            @endforelse
        </tbody>

        {{-- La fila de totales. Sólo existe si alguna columna declaró uno, y se
             queda pegada al fondo del área: en una tabla con scroll, un total
             al final de las filas obliga a bajar hasta él, que es lo contrario
             de lo que se le pide a un total. --}}
        @if ($conTotal !== [])
            {{-- El pie ya se pega abajo; las celdas fijadas heredan su fondo. --}}
            <tfoot class="sticky bottom-0 z-10 bg-panel-alt">
                <tr class="border-t border-line-strong bg-panel-alt">
                    @if ($selectable)
                        <td style="{{ $fijadaSeleccion() }}" class="w-12 px-4 py-2.5"></td>
                    @endif

                    @foreach ($visibles as $header)
                        @php
                            $bloque = 'summary_'.str_replace('.', '_', $header['index']);
                            $total = $summary[$header['index']] ?? null;
                        @endphp
                        <td style="{{ $fijada($header) }}"
                            class="{{ 'text-'.($header['align'] ?? 'left') }} whitespace-nowrap px-4 py-2.5 text-sm font-medium text-content tabular-nums">
                            @if ($total === null)
                                <span class="text-content-subtle">—</span>
                            @elseif (isset($$bloque))
                                {{ $$bloque($total) }}
                            @else
                                {{ \Illuminate\Support\Number::format((float) $total, maxPrecision: 2, locale: app()->getLocale()) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tfoot>
        @endif

    </table>
</div>
</div>
