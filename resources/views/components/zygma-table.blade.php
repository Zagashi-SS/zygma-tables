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
    // Las filas hijas, si la tabla las tiene (LDT-55). `childHeaders` son las
    // columnas de `childColumns()`; `childRows` es un callable que, dada una
    // fila, devuelve su colección de hijas o `null` si está cerrada.
    //
    // Un callable y no la colección ya resuelta porque quien sabe si una fila
    // está abierta es el componente, no la vista — y el filtro de «un padre no
    // es hija de sí mismo» vive con él.
    'childHeaders' => [],
    'childRows' => null,
    // Y cómo se marca lo desplegado, si la tabla selecciona: `childSelected`
    // dice si una hija cuenta, y `childState` cómo se pinta la casilla del
    // padre —`all`, `partial` o `none`—. Callables por lo mismo que
    // `childRows`: quién está marcado lo sabe el componente.
    'childSelected' => null,
    'childState' => null,
    // La fila que se señala al llegar, por su clave. Es un gesto de LLEGADA y
    // no un estado: late dos veces y se apaga, así que quien la pasa se
    // encarga de que el parámetro no sobreviva a un refresco.
    //
    // Distinta de `pinnedRow`, que es «no la pierdas de vista» y dura. Se
    // pueden combinar: fijar garantiza que esté a la vista aunque la paginación
    // la mandara a otra página, y el resalte dice cuál es.
    'highlight' => null,
    // El agrupamiento, si lo hay: la columna que devuelve `activeGroup()` y el
    // mapa de totales de `groupCounts()`. El motor no decide agrupar ni ordena
    // por la clave —eso es de `applyGroup()`—: solo detecta que la clave cambió
    // respecto a la fila anterior y abre un grupo (LDT-44).
    'group' => null,
    'groupCounts' => [],
    // Las filas seguidas de un mismo grupo (LDT-104), sin fila de encabezado:
    // un closure que da la clave de cada fila. Las seguidas con la misma clave
    // se juntan, y una `null` no se junta con nadie. No ordena: junta lo que
    // llega seguido, que es lo que ordenó la app.
    'rowGroup' => null,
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
    // Un método del componente que se llama con la clave de la fila al
    // pulsarla, para abrir un detalle rápido sin navegar (LDT-57). Solo en modo
    // tabla: en modo ficha, pulsar la fila la despliega.
    'rowClick' => null,
    // Un clic en una celda editable abre su editor, en vez del doble clic
    // (LDT-75). Para las hojas que se teclean de corrido, como una captura; en
    // un listado, un clic para seleccionar o copiar abriría editores sin
    // querer, por eso no es lo de siempre.
    'editOnClick' => false,
    // El método del componente que agrega una fila, si Enter en la última
    // fila tiene que pedir otra (LDT-80): Enter que guarda abajo del todo, en
    // la última página, la pide; Ctrl+Enter la pide desde cualquier celda. La
    // app la inserta y la activa con `zygma-table-activar`, como con su botón.
    'appendOnEnter' => null,
    // Modo hoja (LDT-94): la rejilla como una hoja de cálculo, con el criterio
    // estricto de la celda de zygma-ui (DUI-36). El recuadro de la activa es el
    // único borde, también al editar: va encima del editor, y con un error
    // pasa a rojo. El editor no lleva borde ni margen, y lo que flota debajo
    // va plano. Sin la prop, como en LDT-92.
    'sheet' => false,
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

    // La columna del chevrón, si la tabla despliega hijas (LDT-55). Tiene
    // columna propia, pegada a la de casillas, y no vive dentro de la identidad:
    // ahí empujaba el nombre según hubiera chevrón o no, y el ojo buscaba el
    // gesto en un sitio distinto en cada tabla.
    $expandible = (bool) $childRows;

    // Cuántas columnas pinta la vista por su cuenta antes de las declaradas.
    // Todo `colspan` que cruce la fila entera las suma.
    $prefijas = ($selectable ? 1 : 0) + ($expandible ? 1 : 0);

    // Lo mismo que `$fijadaSeleccion`, un paso a la derecha si hay casillas.
    $fijadaDespliegue = function (int $plano = 3) use ($hayFijadas, $selectable): string {
        return $hayFijadas
            ? 'position: sticky; left: '.($selectable ? '2rem' : '0').'; z-index: '.$plano.'; background-color: inherit;'
            : '';
    };

    // El desplazamiento que da el motor cuenta las columnas declaradas. Las de
    // selección y despliegue no lo son —las pinta esta vista—, así que su ancho
    // se suma aquí: es el único sitio que sabe si existen. Los anchos son los
    // de sus clases: `w-8` la casilla y `w-6` el chevrón.
    $anchoPrefijas = ($selectable ? 2 : 0) + ($expandible ? 1.5 : 0);
    $origen = $anchoPrefijas > 0 ? $anchoPrefijas.'rem' : null;


    $fijada = function (array $header, int $plano = 2) use ($origen): string {
        // La de acciones va al final y se pega siempre a la derecha (LDT-56):
        // en una tabla ancha, el «⋮» sigue a mano mientras se recorren las
        // demás. Su sombra no va aquí: sólo sale mientras queda tabla debajo, y
        // eso lo resuelve `_scroll.css` con las celdas `[data-acciones]`
        // (LDT-126).
        // En la cabecera (plano 7) no hereda el fondo: la piel ya le da uno
        // opaco, y el de la fila es otro tono — la columna se veía resaltada
        // sin que nadie la hubiera fijado.
        if ($header['index'] === 'action') {
            return sprintf(
                'position: sticky; right: 0; z-index: %d;%s',
                $plano,
                $plano === 7 ? '' : ' background-color: inherit;',
            );
        }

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

    // Lo que hay que corregir en cada celda de una fila, si el componente lo
    // dice con `cellIssues($row)`: índice de columna ⇒ motivo (LDT-81). Se
    // pregunta igual que los ajustes, sin exigirlo. Es «se guardó, pero hay
    // que corregirlo», y no se mezcla con el error de una celda que no se
    // guardó, que es de la celda abierta y flota debajo de ella.
    $problemasDe = fn (object $row): array => isset($this) && method_exists($this, 'cellIssues')
        ? $this->cellIssues($row)
        : [];

    // Redimensionar exige `fixed`, que la tabla lo ofrezca y un componente que
    // guarde el ancho: el mango llama a `$wire` y nombra la variable con
    // `$this`. Pintada suelta y con algún ancho, la tabla reventaba (LDT-90).
    $redimensionable = $fixed && isset($this) && $permite('resize');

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

    // Los grupos de columnas (LDT-90): una banda sobre los encabezados, con
    // una celda por tramo de columnas seguidas del mismo grupo —las que no
    // tienen grupo se juntan en una vacía—, y una línea más marcada en la
    // primera columna de cada tramo, de arriba abajo. Sin grupos, ni banda ni
    // `<colgroup>`: la tabla queda como estaba.
    //
    // El tramo se parte también donde cambia lo fijo: una celda con `colspan`
    // no puede ser fija sólo en parte, así que la de las columnas fijas se fija
    // con ellas y el grupo sigue, sin repetir el rótulo, en la de al lado. Se
    // calcula sobre las visibles en su orden, así que esconder o mover una
    // columna rehace la banda en el siguiente render.
    $tramos = [];
    if (array_filter(array_column($visibles, 'columnGroup')) !== []) {
        $huecos = [];
        if ($selectable) {
            $huecos[] = ['grupo' => null, 'fija' => $hayFijadas ? 'izquierda' : null, 'estilo' => $fijadaSeleccion(7), 'header' => null];
        }
        if ($expandible) {
            $huecos[] = ['grupo' => null, 'fija' => $hayFijadas ? 'izquierda' : null, 'estilo' => $fijadaDespliegue(7), 'header' => null];
        }
        foreach ($visibles as $i => $header) {
            $huecos[] = [
                'grupo' => $header['columnGroup'] ?? null,
                'fija' => match (true) {
                    $header['index'] === 'action' => 'derecha',
                    (bool) ($header['pinned'] ?? false) => 'izquierda',
                    default => null,
                },
                'estilo' => $fijada($header, 7),
                'header' => $i,
            ];
        }

        foreach ($huecos as $hueco) {
            $anterior = $tramos === [] ? null : $tramos[array_key_last($tramos)];
            $corte = str_contains($hueco['estilo'], 'box-shadow');

            if ($anterior !== null && $anterior['grupo'] === $hueco['grupo'] && $anterior['fija'] === $hueco['fija']) {
                $tramos[array_key_last($tramos)]['colspan']++;
                $tramos[array_key_last($tramos)]['corte'] = $anterior['corte'] || $corte;

                continue;
            }

            if ($anterior !== null && $anterior['grupo'] !== $hueco['grupo'] && $hueco['header'] !== null) {
                $visibles[$hueco['header']]['groupStart'] = true;
            }

            $tramos[] = [
                'grupo' => $hueco['grupo'],
                // Partido por lo fijo, el grupo sigue: el rótulo ya está a la izquierda.
                'rotulo' => $anterior !== null && $anterior['grupo'] === $hueco['grupo'] ? null : $hueco['grupo'],
                'fija' => $hueco['fija'],
                'colspan' => 1,
                // La sombra del corte la pone la celda de banda entera, no la
                // de su primera columna: va al final del tramo.
                'estilo' => $hueco['fija'] === 'izquierda' ? preg_replace('/ ?box-shadow:[^;]*;/', '', $hueco['estilo']) : $hueco['estilo'],
                'corte' => $hueco['fija'] === 'izquierda' && $corte,
                'inicio' => $anterior !== null && $anterior['grupo'] !== $hueco['grupo'],
            ];
        }
    }
    // La tabla se recorre con el teclado sólo si quien mira puede editar algo
    // (LDT-71). Una de sólo lectura pinta lo de siempre: con `role="grid"`, el
    // lector de pantalla la trataría como la aplicación que no es.
    $rejilla = array_filter(array_column($visibles, 'editable')) !== [];
    // Las opciones de cada select editable viajan una vez, en la tabla, y no
    // en cada celda: con un catálogo de cien bancos, repetirlas en 25 filas
    // eran ~90 KB por render, y guardar repinta (LDT-72). Como pares y no como
    // objeto, porque JavaScript reordena las claves numéricas de un objeto.
    // Las de cada fila (LDT-105) no: viajan en su celda.
    $opciones = collect($visibles)
        ->filter(fn (array $header): bool => ($header['editable'] ?? null) === 'select' && is_array($header['options']))
        ->mapWithKeys(fn (array $header): array => [$header['index'] => collect($header['options'])
            ->map(fn (string $rotulo, string|int $valor): array => [(string) $valor, $rotulo])
            ->values()
            ->all()])
        ->all();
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

    // Las del padre y las de la hija en el mismo inventario: un bloque
    // `@cell('child.x')` es tan declarado como uno del padre, y dejarlas fuera
    // hacía que la garantía las rechazara por «no corresponde a ninguna
    // columna» — que es justo lo contrario de lo que protege (LDT-9, LDT-55).
    foreach ([...$headers, ...$childHeaders] as $header) {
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

    // Un `@editor` que no nombra ninguna columna es una errata, y revienta
    // como un `@cell` huérfano (LDT-78). Que la columna no sea editable PARA
    // QUIEN MIRA no lo es: sin el permiso, el bloque sobra y no se usa.
    $columnas = array_map(fn (array $header): string => 'editor_' . str_replace('.', '_', $header['index']), $headers);
    $editores = array_filter(array_keys(get_defined_vars()), fn (string $variable): bool => str_starts_with($variable, 'editor_'));

    if ($huerfano = array_diff($editores, $columnas)) {
        throw new LogicException('El bloque @editor «' . substr((string) reset($huerfano), 7) . '» no corresponde a ninguna columna de la tabla.');
    }
@endphp

{{-- La lógica de las celdas editables, una vez por página y sólo si quien
     mira puede editar algo (LDT-131). Va como asset de Livewire: llega antes
     de que Alpine inicie la tabla en la primera carga, con `wire:navigate` y
     en un componente que entra después, y no vuelve a viajar al repintar.
     Cada celda sólo lleva sus datos; antes llevaba la lógica entera. --}}
@if ($rejilla)
    @assets
        <script>{!! app('zygma-tables.celda') !!}</script>
    @endassets
@endif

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
{{-- `wire:ignore.self`: Livewire sigue repintando lo de dentro, pero deja en paz
     los atributos de esta caja, que son fijos. Sin eso, cada render le quitaba
     el `style` donde se escriben `--zygma-table-cabecera`, `--zygma-table-banda` y
     `--zygma-table-acciones`, y la banda de grupos y la fila fijada se
     despegaban de la cabecera hasta recargar (LDT-90). --}}
<div class="zygma-table-scroll overflow-x-auto rounded-lg border border-line"
    wire:ignore.self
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
            // Y la banda de los grupos, bajo la que se pega la fila de
            // encabezados (LDT-90).
            // Y cuánto miden las columnas fijas, contra cuyo borde se pegan los
            // rótulos de la banda al desplazar. Van seguidas desde la
            // izquierda, así que basta sumarlas: su posición dependería de
            // dónde está la caja y de cuánto se ha desplazado.
            const medir = () => {
                $el.style.setProperty('--zygma-table-cabecera', cabecera.offsetHeight + 'px');
                $el.style.setProperty('--zygma-table-banda', (cabecera.querySelector('tr[data-banda]')?.offsetHeight ?? 0) + 'px');
                const fijas = [...cabecera.querySelectorAll('tr:not([data-banda]) th')].filter((th) => th.style.left);
                $el.style.setProperty('--zygma-table-fijas', fijas.reduce((suma, th) => suma + th.offsetWidth, 0) + 'px');
            };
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
    {{-- La celda activa y el teclado (LDT-71). Sólo una celda tiene
         `tabindex=0` —la activa—, así que Tab entra y sale de la tabla de un
         golpe, y dentro se mueve con flechas, Home y End; Tab salta entre las
         editables. La activa se guarda por fila y columna y no por elemento:
         un render del servidor sustituye celdas, pero no cambia sus claves.

         Los métodos que llaman las celdas reciben la celda de la que parten y
         no usan `$el`: llamados desde el `x-data` de una celda, `$el` sería
         ella y no la tabla. --}}
    @php
        // Los atributos de la rejilla se arman aquí y la etiqueta no lleva
        // ninguna directiva (LDT-74). Livewire rodea cada condicional de Blade
        // con marcadores de morph salvo los que cree dentro de una etiqueta, y
        // lo decide
        // buscando hacia atrás el último `<` seguido de letra: el `<td>` de un
        // comentario de este JS lo engañó, el marcador cayó entre los atributos
        // del `<table>` y su `-->` se pintó como un «>» suelto, en todas las
        // tablas. La bolsa escapa los valores y el navegador los devuelve tal
        // cual a Alpine.
        $rejillaJs = <<<'JS'
            {
                activa: null,
                // A qué celda se llega con Tab o un clic: la que lo pida se
                // abre al tomar el foco (LDT-93). Las flechas no lo apuntan.
                abrirEn: null,
                // La fila de la última celda no combinada: al salir de una
                // combinada por un lado, se vuelve a ella (LDT-106).
                origen: null,
                soltar: null,
                // Si un bloque pegado está guardándose (LDT-118).
                pegando: false,
                // Un rango en una columna (LDT-135): la celda donde empezó y,
                // con la activa, las filas que abarca. `conservarRango` lo
                // deja vivo en el siguiente foco: el de Mayús, o el de volver
                // a la activa tras guardar. Cualquier otro foco lo suelta.
                ancla: null,
                rango: null,
                conservarRango: false,
                // No se relee al repintar: unas opciones que cambian entre
                // renders de la misma página no llegarían al select.
                opciones: OPCIONES,
                // `edit-on-click`: lo leen las celdas al pulsarlas (LDT-75).
                editaConUnClic: UN_CLIC,

                init() {
                    this.adelantarPiezas();
                    this.reponer();
                    this.soltar = window.Livewire?.hook('morphed', ({ el }) => {
                        if (! el.contains(this.$el)) return;
                        this.adelantarPiezas();
                        this.reponer();
                        this.recalcularRango();
                    });
                },

                // Los scripts y las hojas de estilo de los moldes de `@editor`
                // van una vez al documento (LDT-94). Sin nombrar sus etiquetas
                // con los ángulos: este JS sale tal cual en el HTML, y Livewire
                // busca esas etiquetas con una expresión que, sin el cierre,
                // recorre la página entera y se rinde. Un componente que los pinta con `@once`
                // sólo los deja en el primer molde: abrir antes otra columna lo
                // dejaba sin registrar. Y dentro del molde se ejecutaban en cada
                // copia. Se sacan al montar y tras cada render, por si el
                // servidor los vuelve a pintar, y nunca se repiten.
                adelantarPiezas() {
                    const hechas = (window.zygmaTablePiezas ??= new Set());
                    for (const molde of this.$el.querySelectorAll('template[data-editor-de]')) {
                        // Sólo lo que se ejecuta o se aplica. Un script de datos
                        // —el catálogo en JSON de un desplegable— es del
                        // componente, y cada copia lo necesita en su sitio.
                        const piezas = [...molde.content.querySelectorAll('script, style')]
                            .filter((p) => p.tagName === 'STYLE' || ! p.type || /javascript|module/i.test(p.type));
                        for (const pieza of piezas) {
                            const clave = pieza.tagName + pieza.textContent;
                            if (! hechas.has(clave)) {
                                hechas.add(clave);
                                const copia = document.createElement(pieza.tagName);
                                for (const { name, value } of pieza.attributes) copia.setAttribute(name, value);
                                copia.textContent = pieza.textContent;
                                document.head.append(copia);
                            }
                            pieza.remove();
                        }
                    }
                },

                destroy() {
                    this.soltar?.();
                },

                // Si un render se llevó la fila activa —se ordenó, se filtró,
                // salió del filtro al guardar—, la activa vuelve a la primera:
                // sin ninguna con `tabindex=0`, Tab ya no entraría en la tabla.
                // Si se llevó sólo su columna —la escondió un `hiddenIf()`—, se
                // queda en la fila, que es donde se estaba trabajando (LDT-103).
                reponer() {
                    const fila = this.activa?.fila;
                    // Entre las celdas de su fila están las combinadas que la
                    // abarcan: si la fila se unió a un grupo, su celda quedó
                    // dentro de una, y se sigue en ella desde esa fila (LDT-112).
                    let destino = fila && (this.celdasDe(this.$el, fila).find((c) => c.dataset.columna === this.activa.columna)
                        ?? this.buscar(this.$el, { fila }));
                    if (destino && destino.dataset.fila !== fila) this.origen = fila;
                    destino ??= this.$el.querySelector('[data-celda]');
                    if (! destino || ! this.esActiva(destino)) {
                        this.activa = destino && { fila: destino.dataset.fila, columna: destino.dataset.columna };
                    }
                },

                // Lee la dirección de la celda al evaluarse, no al pintarse: las
                // filas no llevan `wire:key`, así que el morph reutiliza un
                // `<td>` para otra fila, le cambia los `data-*` y deja a Alpine
                // con la expresión de antes. Con la clave escrita en la
                // expresión, ninguna celda coincidía tras filtrar.
                esActiva(celda) {
                    return this.activa?.fila === celda.dataset.fila && this.activa?.columna === celda.dataset.columna;
                },

                // Sin columna, la primera editable de la fila, o su primera celda.
                buscar(tabla, { fila, columna = null }) {
                    const deLaFila = `[data-fila='${CSS.escape(String(fila))}']`;
                    return columna
                        ? tabla.querySelector(`[data-celda]${deLaFila}[data-columna='${CSS.escape(columna)}']`)
                        : tabla.querySelector(`[data-editable]${deLaFila}`) ?? tabla.querySelector(`[data-celda]${deLaFila}`);
                },

                // La fila en la que se está. En una celda combinada, que es de
                // todas las del grupo, la de la que se llegó si es del grupo, o
                // la primera (LDT-106).
                filaDe(celda) {
                    const cubre = celda.closest('[data-cubre]')?.dataset.cubre.split(' ');
                    if (! cubre) return celda.dataset.fila;
                    return cubre.includes(this.origen) ? this.origen : cubre[0];
                },

                // Las celdas de una fila tal como se ven: las suyas y las
                // combinadas que la abarcan desde una fila de arriba, en el orden
                // de las columnas. En el DOM, una combinada sólo está en la
                // primera fila del grupo, y las flechas la saltaban (LDT-106).
                celdasDe(tabla, fila) {
                    const llave = CSS.escape(String(fila));
                    const propias = tabla.querySelectorAll(`[data-celda][data-fila='${llave}']`);
                    const combinadas = [...tabla.querySelectorAll(`[data-cubre~='${llave}']`)]
                        .map((td) => (td.matches('[data-celda]') ? td : td.querySelector('[data-celda]')));
                    return [...new Set([...propias, ...combinadas])]
                        .filter(Boolean)
                        .sort((a, b) => Number(a.dataset.orden) - Number(b.dataset.orden));
                },

                // Las filas en el orden en que se ven. Las de los encabezados
                // de grupo y las hijas no tienen celdas, y no cuentan.
                filasEnOrden(tabla) {
                    return [...new Set([...tabla.querySelectorAll('[data-celda][data-fila]')].map((c) => c.dataset.fila))];
                },

                // El rango va de la ancla a la activa, en su columna y en el
                // orden en que se ven (LDT-135). Se calcula al moverse y tras
                // cada render, y las celdas sólo preguntan si su fila está: así
                // un morph que cambia las celdas no lo borra.
                recalcularRango() {
                    const { ancla, activa } = this;
                    if (! ancla || ancla.columna !== activa?.columna || ancla.fila === activa.fila) {
                        this.rango = null;
                        return;
                    }
                    const filas = this.filasEnOrden(this.$el);
                    const [a, b] = [filas.indexOf(ancla.fila), filas.indexOf(activa.fila)];
                    if (a < 0 || b < 0) {
                        this.soltarRango();
                        return;
                    }
                    this.rango = { columna: activa.columna, filas: filas.slice(Math.min(a, b), Math.max(a, b) + 1) };
                },

                soltarRango() {
                    this.ancla = null;
                    this.rango = null;
                },

                // Lo pregunta cada celda, también la combinada: está si alguna
                // de sus filas está.
                enRango(celda) {
                    const rango = this.rango;
                    return rango !== null && celda.dataset.columna === rango.columna
                        && this.clavesDe(celda).some((fila) => rango.filas.includes(fila));
                },

                // Las celdas del rango de arriba abajo, una vez la combinada.
                celdasDelRango(tabla) {
                    if (! this.rango) return [];
                    const { columna, filas } = this.rango;
                    return [...new Set(filas.map((fila) => this.celdasDe(tabla, fila).find((c) => c.dataset.columna === columna)))].filter(Boolean);
                },

                // Las filas de una celda: la suya, o todas las de una combinada.
                clavesDe(celda) {
                    return celda.closest('[data-cubre]')?.dataset.cubre.split(' ') ?? [celda.dataset.fila];
                },

                // La de la misma columna en la fila de arriba o de abajo que la
                // tenga: se saltan los encabezados de grupo y las filas hijas.
                enOtraFila(desde, paso) {
                    const columna = `[data-celda][data-columna='${CSS.escape(desde.dataset.columna)}']`;
                    for (let fila = desde.closest('tr'); (fila = paso < 0 ? fila.previousElementSibling : fila.nextElementSibling);) {
                        const destino = fila.querySelector(columna);
                        if (destino) return destino;
                    }
                    return null;
                },

                // La editable siguiente o anterior en el orden de lectura,
                // aunque se parta de una que no lo es.
                editableVecina(desde, atras) {
                    const todas = [...desde.closest('table').querySelectorAll('[data-editable]')];
                    const despues = (celda) => desde.compareDocumentPosition(celda) & Node.DOCUMENT_POSITION_FOLLOWING;
                    return atras ? todas.findLast((celda) => celda !== desde && ! despues(celda)) : todas.find(despues);
                },

                // La vecina a la que lleva Tab, y queda apuntado que se llega
                // a ella: es una de las dos maneras de llegar (LDT-93).
                llegarPorTab(desde, atras) {
                    const celda = this.editableVecina(desde, atras);
                    this.abrirEn = celda ? { fila: celda.dataset.fila, columna: celda.dataset.columna } : null;
                    return celda;
                },

                // La otra es el ratón. A la celda que ya tiene el foco no se
                // llega: se está escribiendo en ella, y Escape devolvería ahí
                // el foco y la volvería a abrir.
                apuntarClic(evento) {
                    const celda = evento.target.closest('[data-celda]');
                    // Mayús+clic en la columna de la activa extiende el rango
                    // desde ella (LDT-135), sin abrir el editor ni seleccionar
                    // texto. La casilla de la fila tiene su propio Mayús+clic.
                    if (celda && evento.shiftKey && this.activa?.columna === celda.dataset.columna && celda.dataset.columna !== '_seleccion') {
                        evento.preventDefault();
                        this.ancla ??= { ...this.activa };
                        this.abrirEn = null;
                        this.conservarRango = true;
                        celda.focus();
                        return;
                    }
                    // Cualquier otro clic lo suelta, también el que cae en la
                    // activa, que no cambia el foco.
                    this.soltarRango();
                    this.abrirEn = celda && ! celda.contains(document.activeElement)
                        ? { fila: celda.dataset.fila, columna: celda.dataset.columna }
                        : null;
                },

                // Con `append-on-enter`, pide una fila al componente (LDT-80).
                // Lo que la tabla ofrece y si está en la última página se lee
                // de sus atributos, que el morph actualiza, y no del `x-data`,
                // que no se relee: la página cambia con cada render. Sin
                // `forzar`, sólo desde la última página: más abajo hay filas.
                pedirFila(desde, forzar = false) {
                    const tabla = desde.closest('table');
                    const metodo = tabla?.dataset.agregaFila;
                    if (! metodo || (! forzar && tabla.dataset.ultimaPagina !== 'true')) return;
                    $wire.call(metodo);
                },

                mover(evento) {
                    const desde = evento.target;
                    // Ctrl+Enter pide una fila desde cualquier celda. Editando
                    // no llega aquí: lo atiende la celda, que antes guarda.
                    if (evento.key === 'Enter' && (evento.ctrlKey || evento.metaKey) && desde.closest('[data-celda]')) {
                        evento.preventDefault();
                        this.pedirFila(desde, true);
                        return;
                    }
                    // Ctrl+D (⌘D) rellena como en Excel (LDT-134). Editando no
                    // llega aquí: el evento viene del campo, no de la celda.
                    // Con Mayús es otro atajo del navegador, y se le deja.
                    if (evento.key.toLowerCase() === 'd' && (evento.ctrlKey || evento.metaKey) && ! evento.shiftKey && ! evento.altKey && desde.matches('[data-celda]')) {
                        evento.preventDefault();
                        this.rellenar(desde);
                        return;
                    }
                    if (! desde.matches('[data-celda]') || evento.altKey || evento.ctrlKey || evento.metaKey) return;
                    // Escape suelta el rango (LDT-135). Sin rango no es de la
                    // rejilla, y se le deja a quien lo espere.
                    if (evento.key === 'Escape' && this.rango) {
                        evento.preventDefault();
                        this.soltarRango();
                        return;
                    }
                    if (! desde.closest('[data-cubre]')) this.origen = desde.dataset.fila;
                    const fila = this.celdasDe(desde.closest('table'), this.filaDe(desde));
                    const i = fila.indexOf(desde);
                    const destino = {
                        ArrowLeft: () => fila[i - 1],
                        ArrowRight: () => fila[i + 1],
                        Home: () => fila[0],
                        End: () => fila.at(-1),
                        ArrowUp: () => this.enOtraFila(desde, -1),
                        ArrowDown: () => this.enOtraFila(desde, 1),
                        Tab: () => this.llegarPorTab(desde, evento.shiftKey),
                    }[evento.key];
                    if (! destino) return;
                    // Mayús+↑/↓ extiende el rango desde la celda en la que
                    // empezó, sin salir de su columna (LDT-135). Cualquier otro
                    // movimiento lo suelta, también en el borde, donde el foco
                    // no cambia.
                    if (evento.shiftKey && ['ArrowUp', 'ArrowDown'].includes(evento.key) && desde.dataset.columna !== '_seleccion') {
                        this.ancla ??= { fila: desde.dataset.fila, columna: desde.dataset.columna };
                        this.conservarRango = true;
                    } else {
                        this.soltarRango();
                    }
                    const celda = destino();
                    // En el borde, Tab sale de la tabla como siempre; las
                    // flechas se paran igual, para no desplazar la caja.
                    if (celda || evento.key !== 'Tab') evento.preventDefault();
                    celda?.focus();
                    this.conservarRango = false;
                },

                // La celda que recibe el foco queda activa y entera a la vista
                // (LDT-84). El navegador sólo desplaza lo que está del todo
                // fuera, y no sabe de lo fijo: una celda tapada por las
                // columnas fijas o por la cabecera le parece visible. Se
                // desplaza la caja lo justo, en cada eje, hasta que quede entre
                // lo fijo y el borde.
                alEnfocar(evento) {
                    const celda = evento.target.closest('[data-celda]');
                    if (! celda) return;
                    this.activa = { fila: celda.dataset.fila, columna: celda.dataset.columna };
                    // Un foco que no viene de Mayús suelta el rango (LDT-135):
                    // un clic, Tab, el Enter que baja tras guardar, o el editor
                    // que se abre dentro de la celda.
                    if (! this.conservarRango) this.ancla = null;
                    this.conservarRango = false;
                    this.recalcularRango();

                    // Llegó con Tab o un clic, y la columna se abre al llegar.
                    // Lo apuntado se gasta aquí, llegue o no.
                    const llega = this.abrirEn?.fila === celda.dataset.fila && this.abrirEn?.columna === celda.dataset.columna;
                    this.abrirEn = null;
                    if (llega && celda.hasAttribute('data-abre-al-llegar')) celda.dispatchEvent(new CustomEvent('zygma-table-abrir'));

                    const casilla = celda.closest('td');
                    if (! casilla || getComputedStyle(casilla).position === 'sticky') return;
                    const r = casilla.getBoundingClientRect();
                    const caja = (eje) => {
                        for (let el = this.$el.parentElement; el; el = el.parentElement) {
                            const estilo = getComputedStyle(el);
                            const desborda = eje === 'x' ? el.scrollWidth > el.clientWidth : el.scrollHeight > el.clientHeight;
                            if (desborda && /auto|scroll/.test(eje === 'x' ? estilo.overflowX : estilo.overflowY)) return el;
                        }
                        return null;
                    };

                    const ancho = caja('x');
                    if (ancho) {
                        let izquierda = ancho.getBoundingClientRect().left + ancho.clientLeft;
                        let derecha = izquierda + ancho.clientWidth;
                        for (const otra of casilla.parentElement.children) {
                            const estilo = getComputedStyle(otra);
                            if (otra === casilla || estilo.position !== 'sticky') continue;
                            if (estilo.left !== 'auto') izquierda = Math.max(izquierda, otra.getBoundingClientRect().right);
                            else if (estilo.right !== 'auto') derecha = Math.min(derecha, otra.getBoundingClientRect().left);
                        }
                        if (r.left < izquierda) ancho.scrollLeft -= izquierda - r.left;
                        else if (r.right > derecha) ancho.scrollLeft += Math.min(r.right - derecha, r.left - izquierda);
                    }

                    const alto = caja('y');
                    if (alto) {
                        let arriba = alto.getBoundingClientRect().top + alto.clientTop;
                        const abajo = arriba + alto.clientHeight;
                        // Lo que se pega son sus celdas, no el `thead`, que se va con el scroll.
                        const encabezado = this.$el.tHead?.rows[this.$el.tHead.rows.length - 1]?.cells[0];
                        if (encabezado && getComputedStyle(encabezado).position === 'sticky') {
                            arriba = Math.max(arriba, encabezado.getBoundingClientRect().bottom);
                        }
                        if (r.top < arriba) alto.scrollTop -= arriba - r.top;
                        else if (r.bottom > abajo) alto.scrollTop += Math.min(r.bottom - abajo, r.top - arriba);
                    }
                },

                // Para la app: `$this->dispatch('zygma-table-activar', fila: $id)`
                // activa la primera editable de esa fila, o la de `columna:`.
                // Tras el tick, por si el evento llega antes que el morph.
                activar(detalle) {
                    this.$nextTick(() => {
                        // Si ya se escribe en ella, no se le quita el foco al
                        // editor: el blur guardaría a medias (LDT-92).
                        const celda = this.buscar(this.$el, detalle);
                        if (celda && ! celda.contains(document.activeElement)) celda.focus();
                    });
                },

                // Ctrl+C sobre una celda que no se edita copia el texto que se
                // ve (LDT-113). La editable copia su valor ella misma, y la de
                // un reemplazo no copia nada: aquí copiaría su máscara.
                copiarLectura(evento) {
                    const celda = evento.target;
                    if (! celda.matches?.('[data-celda]:not([data-editable])')) return;
                    evento.preventDefault();
                    evento.clipboardData.setData('text/plain', celda.innerText.trim());
                },

                // Ctrl+V sobre una celda sin editar pega un bloque copiado de
                // una hoja de cálculo (LDT-118): filas por salto de línea y
                // celdas por tabulador, desde la activa hacia la derecha y
                // hacia abajo. Una sola celda es un bloque de uno (LDT-113).
                // Editando, el evento viene del campo y es suyo.
                //
                // Aquí sólo se decide qué celda recibe cada valor, porque es lo
                // que se ve. Leerlo —el rótulo de un select, Sí o No— y
                // guardarlo es de `pasteCells()`, en el servidor, de una vez.
                async pegarBloque(evento) {
                    if (! evento.target.matches?.('[data-celda]')) return;
                    evento.preventDefault();
                    if (this.pegando) return;
                    // Una hoja de cálculo añade un salto de línea al final.
                    const texto = (evento.clipboardData?.getData('text') ?? '').replace(/\r?\n$/, '');
                    // Sin tabuladores, en una columna de varias líneas es una
                    // nota copiada de otro sitio y no una lista (LDT-111).
                    // ponytail: una celda con saltos de línea copiada de una hoja
                    // de cálculo llega entre comillas y aquí se parte en filas;
                    // leer las comillas cuando alguien lo necesite.
                    const bloque = evento.target.hasAttribute('data-multilinea') && ! texto.includes('\t')
                        ? [[texto]]
                        : texto.split(/\r?\n/).map((fila) => fila.split('\t'));

                    const tabla = this.$el;
                    // Con un rango (LDT-135), un valor solo lo llena entero,
                    // como en Excel, y un bloque empieza en su primera celda.
                    const rango = this.celdasDelRango(tabla);
                    if (rango.length > 1 && bloque.length === 1 && bloque[0].length === 1) {
                        this.copiarEn(tabla, bloque[0][0], rango);
                        return;
                    }
                    const inicio = rango[0] ?? evento.target;
                    const filas = this.filasEnOrden(tabla);
                    const desde = filas.indexOf(this.filaDe(inicio));
                    // Las columnas, las de la fila de la activa a partir de ella.
                    const deLaActiva = this.celdasDe(tabla, this.filaDe(inicio));
                    const columnas = deLaActiva.slice(deLaActiva.indexOf(inicio)).map((c) => c.dataset.columna);

                    const celdas = [];
                    const llenas = new Set();
                    const caben = filas.length - desde;
                    bloque.slice(0, caben).forEach((valores, i) => {
                        const deLaFila = this.celdasDe(tabla, filas[desde + i]);
                        valores.slice(0, columnas.length).forEach((text, j) => {
                            const celda = deLaFila.find((c) => c.dataset.columna === columnas[j]);
                            // La que no se edita se salta sin correr las demás:
                            // cada valor va a la columna que tiene debajo. Una
                            // combinada es una celda: la llena la primera fila
                            // del bloque que cae en ella, y se guarda en todas
                            // las que cubre, como al teclearla (LDT-107).
                            if (! celda?.matches('[data-editable]') || llenas.has(celda)) return;
                            llenas.add(celda);
                            celdas.push({ keys: this.clavesDe(celda), index: columnas[j], text });
                        });
                    });
                    // Las que no caben se piden nuevas, al final, sólo desde la
                    // última página: más arriba, debajo hay filas de otras
                    // páginas, y las nuevas no quedarían debajo. Llevan las
                    // columnas que se editan en la fila de la activa.
                    const fuera = bloque.slice(caben);
                    const editables = deLaActiva.slice(deLaActiva.indexOf(inicio)).map((c) => c.matches('[data-editable]'));
                    const nuevas = tabla.dataset.ultimaPagina === 'true'
                        ? fuera.map((valores) => valores.slice(0, columnas.length)
                            .map((text, j) => ({ index: columnas[j], text }))
                            .filter((_, j) => editables[j]))
                        : [];
                    if (! celdas.length && ! nuevas.length) return;

                    const { ultima, creadas } = await this.guardarPegado(tabla, celdas, nuevas);
                    // Lo que no cupo se dice en la última, como lo que no entra
                    // al teclear (LDT-89); un error en ella lo tapa.
                    const sobran = fuera.length - creadas.length;
                    if (ultima && sobran > 0) Alpine.$data(ultima).aviso = NO_CUPIERON.replace(':n', sobran);
                },

                // Ctrl+D (LDT-134): copiar la de arriba y pegarla en ésta. Con
                // un rango, la primera en todas las demás (LDT-135). El texto
                // es el de Ctrl+C, y se guarda como lo pegado: un select busca
                // su rótulo entre las opciones de cada fila, así que un
                // Producto que el Banco de esa fila no tiene se marca y no se
                // guarda.
                rellenar(activa) {
                    const tabla = activa.closest('table');
                    const rango = this.celdasDelRango(tabla);
                    const [fuente, destinos] = rango.length > 1 ? [rango[0], rango.slice(1)] : [this.enOtraFila(activa, -1), [activa]];
                    if (! fuente) return;
                    // La que no se edita da el texto que se ve, como al copiarla.
                    this.copiarEn(tabla, fuente.matches('[data-editable]') ? Alpine.$data(fuente).textoCopiable() : fuente.innerText.trim(), destinos);
                },

                // Un mismo texto en varias celdas, con un solo `pasteCells()`.
                // La que no se edita no recibe nada, y una combinada se guarda
                // en todas sus filas. La activa se queda donde estaba, con su
                // rango.
                copiarEn(tabla, text, destinos) {
                    const celdas = destinos.filter((c) => c.matches('[data-editable]'))
                        .map((c) => ({ keys: this.clavesDe(c), index: c.dataset.columna, text }));
                    if (text === null || ! celdas.length || this.pegando) return;
                    this.guardarPegado(tabla, celdas, [], this.activa);
                },

                // Guarda con `pasteCells()` de una vez, y tras el repintado
                // cada celda dice si se guardó: la de un valor nuevo es otra,
                // por su `wire:key`, y la que falló conserva su elemento. La
                // activa queda en la última, o vuelve a `enfocar` con su rango.
                // Lo comparten Ctrl+V y Ctrl+D.
                async guardarPegado(tabla, celdas, nuevas = [], enfocar = null) {
                    this.pegando = true;
                    // Un 403 o un 500 rechazan la promesa: sin el `catch`, la
                    // tabla no volvería a pegar.
                    const creadas = (await $wire.pasteCells(celdas, nuevas).catch(() => null)) ?? [];
                    this.pegando = false;

                    const pegadas = [
                        ...celdas.map(({ keys, index }) => [keys[0], index]),
                        ...creadas.flatMap((clave, i) => nuevas[i].map(({ index }) => [clave, index])),
                    ];
                    let ultima = null;
                    for (const [fila, index] of pegadas) {
                        ultima = this.celdasDe(tabla, fila).find((c) => c.dataset.columna === index) ?? null;
                        // Sin error, la bolsa da texto vacío, y la celda marca
                        // la esquina roja con cualquier cosa que no sea `null`.
                        if (ultima) Alpine.$data(ultima).error = $wire.$errors.first(`cells.${fila}.${index}`) || null;
                    }
                    this.conservarRango = enfocar !== null;
                    (enfocar ? this.buscar(tabla, enfocar) : ultima)?.focus();
                    this.conservarRango = false;
                    return { ultima, creadas };
                },
            }
            JS;

        $atributosDeLaTabla = new \Illuminate\View\ComponentAttributeBag($rejilla ? [
            'role' => 'grid',
            'x-data' => strtr($rejillaJs, [
                'OPCIONES' => \Illuminate\Support\Js::from($opciones)->toHtml(),
                'UN_CLIC' => $editOnClick ? 'true' : 'false',
                'NO_CUPIERON' => \Illuminate\Support\Js::from(__('zygma-tables::table.editor.paste_rows_left'))->toHtml(),
            ]),
            'x-on:keydown' => 'mover($event)',
            'x-on:focusin' => 'alEnfocar($event)',
            'x-on:pointerdown' => 'apuntarClic($event)',
            'x-on:copy' => 'copiarLectura($event)',
            'x-on:paste' => 'pegarBloque($event)',
            'x-on:zygma-table-activar.window' => 'activar($event.detail)',
            'data-agrega-fila' => $appendOnEnter,
            // Con `$rows` paginado, si no hay más páginas; una colección es
            // toda la tabla.
            'data-ultima-pagina' => $rows instanceof \Illuminate\Contracts\Pagination\Paginator && $rows->hasMorePages() ? 'false' : 'true',
        ] : []);
    @endphp
    <table {{ $atributosDeLaTabla->class(['w-full border-collapse text-sm', 'table-fixed' => $fixed]) }}>

        {{-- Los editores propios, una vez por columna y no por fila (LDT-78):
             la celda copia el suyo al abrirse. Van en un `<template>`, inerte
             hasta entonces. --}}
        @foreach ($visibles as $header)
            @php $bloqueEditor = 'editor_' . str_replace('.', '_', $header['index']); @endphp
            @if (($header['editable'] ?? null) !== null && isset($$bloqueEditor))
                <template data-editor-de="{{ $header['index'] }}">{{ $$bloqueEditor() }}</template>
            @endif
        @endforeach

        {{-- Con grupos (LDT-90), los anchos van en un `<colgroup>`: con
             `table-layout: fixed` el navegador los lee de la primera fila, y
             la primera pasa a ser la banda, cuyas celdas abarcan varias. --}}
        @if ($tramos !== [])
            <colgroup>
                @if ($selectable)<col style="width: 2rem">@endif
                @if ($expandible)<col style="width: 1.5rem">@endif
                @foreach ($visibles as $header)
                    @if ($header['index'] === 'action')
                        <col data-columna="action" style="width: var(--zygma-table-acciones, {{ $header['width'] ?: '6.5rem' }})">
                    @else
                        <col data-columna="{{ $header['index'] }}" @if (! empty($header['width'])) style="width: {{ $header['width'] }}" @endif>
                    @endif
                @endforeach
            </colgroup>
        @endif

        <thead class="bg-panel-alt text-left">
            {{-- La banda de los grupos (LDT-90). No se recorre con el teclado:
                 no es de datos. Se pega arriba como el resto de la cabecera, y
                 la fila de encabezados se pega debajo de ella. --}}
            @if ($tramos !== [])
                <tr data-banda class="bg-panel-alt">
                    @foreach ($tramos as $tramo)
                        <th colspan="{{ $tramo['colspan'] }}"
                            @if ($tramo['rotulo'] !== null) scope="colgroup" @else aria-hidden="true" @endif
                            style="{{ $tramo['estilo'] }}{{ $tramo['corte'] ? ' box-shadow: 6px 0 8px -6px rgb(0 0 0 / 0.25);' : '' }}"
                            @class([
                                'whitespace-nowrap px-4 py-1.5 text-left text-xs font-semibold tracking-wide text-content-muted',
                                'zygma-table-inicio-grupo' => $tramo['inicio'],
                            ])>
                            {{-- El rótulo de un tramo que se desplaza se queda
                                 junto al borde de lo fijo mientras su grupo
                                 siga a la vista: al principio de la celda, pasaba
                                 por debajo de las fijas y la banda se quedaba
                                 muda justo sobre las columnas que se veían. --}}
                            @if ($tramo['rotulo'] !== null && $tramo['fija'] === null)
                                <span class="sticky inline-block" style="left: calc(var(--zygma-table-fijas, 0px) + 1rem)">{{ $tramo['rotulo'] }}</span>
                            @else
                                {{ $tramo['rotulo'] }}
                            @endif
                        </th>
                    @endforeach
                </tr>
            @endif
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
                    <th scope="col" style="{{ $fijadaSeleccion(8) }}" data-seleccion class="w-8 px-2 text-center py-3">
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

                @if ($expandible)
                    <th scope="col" style="{{ $fijadaDespliegue(8) }}" data-despliegue class="w-6 px-0 py-3">
                        <span class="sr-only">{{ __('zygma-tables::table.children') }}</span>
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
                            {{-- `data-acciones` como sus celdas del cuerpo: es
                                 por donde `_scroll.css` le pone la sombra
                                 (LDT-126). --}}
                            data-acciones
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
                            'zygma-table-inicio-grupo' => $header['groupStart'] ?? false,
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
                                        // Con grupos, el ancho lo manda su `<col>` (LDT-90).
                                        const columna = $el.closest('table')?.querySelector(`col[data-columna='${CSS.escape(@js($header['index']))}']`);
                                        if (columna) columna.style.width = celda.style.width;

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
                @include('zygma-tables::components.zygma-table.fila', ['row' => $pinnedRow, 'destacada' => true, 'identidad' => $identidad, 'highlight' => $highlight])
            </tbody>
        @endif

        <tbody>
            @php $grupoAnterior = null; @endphp
            {{-- Las claves de las filas seguidas (LDT-104), de antemano: el
                 filete enmarca los grupos de más de una fila, y saber si uno
                 sigue pide mirar la de después. Así el closure corre una vez
                 por fila. --}}
            @php
                $clavesDeFilas = [];
                $llavesDeFilas = [];
                $gruposDeFilas = [];
                $hijasDeFilas = [];
                $problemasDeFilas = [];
                foreach ($rows as $filaDeLaPagina) {
                    // Aquí y no en la fila: la celda combinada junta los de
                    // todas las que cubre (LDT-108).
                    $problemasDeFilas[] = $problemasDe($filaDeLaPagina);
                    $clavesDeFilas[] = $rowGroup ? $rowGroup($filaDeLaPagina) : null;
                    $llavesDeFilas[] = $rowGroup ? (string) $filaDeLaPagina->getKey() : null;
                    $gruposDeFilas[] = $group ? data_get($filaDeLaPagina, $group->groupKey()) : null;
                    // Las hijas se resuelven aquí y no en el bucle: saber si una
                    // fila tiene las suyas abiertas corta su grupo, y llamar al
                    // callable dos veces recorrería la relación dos veces.
                    $hijasDeFilas[] = $childRows ? $childRows($filaDeLaPagina) : null;
                }
                // Si dos filas de la página van juntas: misma clave, y no `null`.
                // Un grupo no cruza las hijas abiertas de una fila ni un
                // encabezado de LDT-44: una celda combinada (LDT-106) las
                // abarcaría.
                $vanJuntas = fn (int $una, int $otra): bool => ($clavesDeFilas[$una] ?? null) !== null
                    && ($clavesDeFilas[$una] ?? null) === ($clavesDeFilas[$otra] ?? null)
                    && ($gruposDeFilas[$una] ?? null) === ($gruposDeFilas[$otra] ?? null)
                    && ($hijasDeFilas[min($una, $otra)] ?? null) === null;
            @endphp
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
                {{-- Se resuelve ANTES de pintar la fila porque las dos cosas
                     lo necesitan: el chevrón, para saber hacia dónde apunta, y
                     las hijas, para pintarse. Llamar al callable dos veces
                     recorrería la relación dos veces por fila. --}}
                @php $hijas = $hijasDeFilas[$loop->index] ?? null; @endphp

                {{-- Si sigue el grupo de la anterior (LDT-104), no repite lo
                     compartido. El filete va donde empieza un grupo de más de
                     una fila y donde termina: las sueltas, que son la mayoría
                     —una persona con una cuenta, una fila sin nombre—, se
                     quedan con el borde de siempre. Se mira sólo la página: un
                     grupo que sigue en la siguiente vuelve a enseñar lo suyo
                     arriba. --}}
                @php
                    $i = $loop->index;
                    $sigueLaAnterior = $i > 0 && $vanJuntas($i, $i - 1);
                    $cortaFilas = $i > 0 && ! $sigueLaAnterior && ($vanJuntas($i, $i + 1) || ($i > 1 && $vanJuntas($i - 1, $i - 2)));
                    // Cuántas filas abarca el grupo que empieza aquí, y cuáles:
                    // la celda combinada las lleva escritas, para que el
                    // teclado la cuente como de cada una (LDT-106).
                    $abarca = 1;
                    $cubre = [$llavesDeFilas[$i] ?? null];
                    while (! $sigueLaAnterior && $vanJuntas($i + $abarca, $i + $abarca - 1)) {
                        $cubre[] = $llavesDeFilas[$i + $abarca];
                        $abarca++;
                    }
                @endphp

                @include('zygma-tables::components.zygma-table.fila', ['identidad' => $identidad, 'highlight' => $highlight, 'childAbierta' => $hijas !== null, 'estadoHijas' => $childState ? $childState($row) : null, 'sigueLaAnterior' => $sigueLaAnterior, 'cortaFilas' => $cortaFilas, 'abarca' => $abarca, 'cubre' => $cubre, 'problemas' => $problemasDeFilas[$i], 'problemasDelGrupo' => array_slice($problemasDeFilas, $i, $abarca)])

                {{-- Y sus hijas, si esta fila está desplegada. Va DESPUÉS de
                     la fila y como hermana suya, no dentro: un `<tr>` sólo
                     admite `<td>`, y el parser de HTML expulsa fuera de la
                     tabla cualquier otra cosa (LDT-55). --}}
                @if ($hijas !== null)
                    @include('zygma-tables::components.zygma-table.hijas', ['row' => $row, 'hijas' => $hijas, 'childHeaders' => $childHeaders, 'childSelected' => $childSelected])
                @endif
            @empty
                {{-- Marcada para que el modo fichas no la tome por una ficha
                     (LDT-61): su celda no tiene rótulo, como la casilla. --}}
                <tr data-vacia>
                    <td colspan="{{ count($visibles) + $prefijas }}" class="px-4 py-10 text-center text-content-muted">
                        {{ $empty ?? __('zygma-tables::table.empty') }}
                    </td>
                </tr>
            @endforelse

            {{-- Una fila más al final, a todo lo ancho, para lo que la vista
                 quiera poner debajo de la última (LDT-77): en una captura, el
                 botón de agregar fila, justo donde va a aparecer la nueva. Sale
                 también con la tabla vacía, que es cuando más falta hace. El
                 motor sólo da el hueco; lo que lleva es de la vista. --}}
            @isset($append)
                <tr data-append class="border-t border-line bg-panel">
                    <td colspan="{{ count($visibles) + $prefijas }}" class="px-2 py-1.5">
                        {{ $append }}
                    </td>
                </tr>
            @endisset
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
                        <td style="{{ $fijadaSeleccion() }}" data-seleccion class="w-8 px-2 text-center py-2.5"></td>
                    @endif

                    @if ($expandible)
                        <td style="{{ $fijadaDespliegue() }}" data-despliegue class="w-6 px-0 py-2.5"></td>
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
