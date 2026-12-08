@props([
    'row',
    'editRoute'         => null,
    'editPermission'    => null,
    'deletePermission'  => null,
    'restorePermission' => null,
    'model'             => 'registro',
    'softDeletes'       => true,
    // `null` decide solo: iconos a la vista hasta tres, menú a partir de ahí.
    // Se fuerza con 'inline', 'menu' o 'reveal'.
    'mode'              => null,
    // Enciende el chinche que fija la fila arriba (LDT-27). Lo pide la tabla,
    // porque depende de que su componente use `HasPinnedRow`.
    'pinnable'          => false,
    // Cuántos controles pinta la celda AL LADO de este componente y no dentro:
    // un interruptor de estado, una chapa accionable, un contador. Entran en la
    // cuenta que decide el modo porque entran en lo que el usuario ve.
    'extra'             => 0,
])
@php
    $isTrashed = $softDeletes && method_exists($row, 'trashed') && $row->trashed();
    $usuario = auth()->user();

    $puedeEditar    = ! $isTrashed && $editRoute && $editPermission && $usuario?->can($editPermission);
    $puedeBorrar    = ! $isTrashed && $deletePermission && $usuario?->can($deletePermission);
    $puedeRestaurar = $isTrashed && $restorePermission && $usuario?->can($restorePermission);

    $id = \Illuminate\Support\Js::from($row->id);

    // Cuántas acciones se van a ver en esta fila, y por tanto cómo se pintan.
    //
    // Se cuenta al pintar y no al declarar porque depende de la fila: los
    // permisos del usuario y si está o no en la papelera deciden cuáles
    // aparecen. Las del slot se cuentan ya renderizadas, por el marcador que
    // deja `<x-ui.table.action>`.
    //
    // `extra` es lo que la celda pinta al lado y este componente no puede ver.
    // Se declara con un número en vez de leerse del DOM porque en Blade no hay
    // ancestro: el componente se renderiza antes de saber dónde lo pusieron.
    // Sin ese número, una celda con un interruptor al lado cuenta tres y elige
    // iconos sueltos mientras el usuario ve cuatro, que es justo el escenario
    // que el corte de tres existe para evitar. El fallo es mudo: la tabla se ve
    // «bien» y sólo se nota contando los glifos a ojo.
    $propias = substr_count($slot->toHtml(), 'data-accion-de-fila');
    $visibles = $propias
        + max(0, (int) $extra)
        + ($pinnable ? 1 : 0)
        + ($puedeEditar ? 1 : 0)
        + ($puedeBorrar ? 1 : 0)
        + ($puedeRestaurar ? 1 : 0);

    // Un modo declarado manda. Sin declarar, hay dos cortes y cada uno cambia
    // lo que el usuario hace con la lista:
    //
    //   hasta 3   se abarcan de un vistazo          → iconos, con tooltip
    //   4 y 5     se leen una por una               → menú con rótulo
    //   6 o más   se buscan, no se leen             → cuadrícula, con tooltip
    //
    // El rótulo aparece justo donde el icono deja de bastar y desaparece
    // cuando leer ocho renglones cuesta más que reconocer ocho iconos. Por eso
    // la cuadrícula recupera el tooltip: es el modo de reconocer, no de leer.
    $modo = in_array($mode, ['inline', 'menu', 'grid', 'reveal'], true)
        ? $mode
        : match (true) {
            $visibles > 5 => 'grid',
            $visibles > 3 => 'menu',
            default => 'inline',
        };

    // Comparación como cadena: la clave puede ser entera, UUID o ULID (LDT-6).
    $filaFijada = $pinnable && (string) $row->getKey() === (string) ($this->pinnedRowKey ?? '');
    $boton = 'flex shrink-0 cursor-pointer items-center justify-center rounded-md p-1.5 transition-colors';
@endphp

{{--
    Las acciones de una fila: un botón en reposo, todas al abrir.

    **En reposo la columna guarda sólo el hueco del interruptor.** Al abrir crece
    hasta caber el grupo y desplaza los datos a la derecha; al cerrar los
    devuelve. Se probó reservando los cuatro huecos desde el principio para que
    nada se moviera, y el precio eran ~140px de vacío delante de cada fila
    durante todo el tiempo que nadie está usando las acciones.

    **El disparador no se mueve.** Es un interruptor: se pulsa en el mismo sitio
    para abrir y para cerrar. Se probó desplazándolo a la derecha del grupo, para
    que hiciera de separador con los datos, y el precio era perseguirlo con el
    segundo clic — que es exactamente lo que un interruptor no debe cobrar. La
    separación la da ahora el `pe-3` del grupo, que no cuesta nada.

    Lo que cambia al abrir es su estado —fondo y color—, no su posición.

    **Con más de tres acciones**, `mode="menu"` en este componente: a partir
    de ahí ni reservando caben, y una fila de seis iconos ya no se lee de un
    vistazo — se busca en ella, que es justo para lo que existe un menú.

    Las tres corrientes —editar, eliminar, restaurar— vienen por props porque las
    tiene toda tabla con borrado suave. Lo que el módulo añada va por el slot,
    con `<x-ui.table.action>`.

    Lo destructivo se confirma con el diálogo de la casa —`confirmDelete()` y
    `confirmRestore()` del complemento de borrado—, que es el estándar en todas
    las acciones de este tipo.

    El id viaja por `Js::from()` y no interpolado a pelo: Livewire evalúa el
    contenido de `wire:click` como expresión, así que una clave que no sea un
    número muere en un SyntaxError antes de salir del navegador (LDT-6).

    Ojo al escribir dentro del `x-data`: Blade no sabe que un comentario de
    JavaScript es un comentario, así que un nombre de componente entre ángulos
    lo intenta renderizar y rompe la plantilla entera.
--}}

<div
    x-data="{
        abierto: false,
        // Lo que mide el grupo abierto, calculado en `ensanchar()`.
        ancho: 0,

        abrir() {
            // Sólo una fila abierta a la vez: dos juegos de botones a la vista
            // no dicen cuál actúa sobre qué.
            window.dispatchEvent(new CustomEvent('zygma-table-fila', { detail: this.$id('fila') }));
            this.abierto = true;

            // Dos fotogramas y no `$nextTick`: en el tick siguiente los
            // componentes de acción anidados todavía no han hecho layout, y
            // alguno mide cero. Midiendo ahí, la columna se calculaba con una
            // pieza de menos y el último icono quedaba recortado.
            requestAnimationFrame(() => requestAnimationFrame(() => this.ensanchar()));
        },

        cerrar() {
            this.abierto = false;
            this.publicarAncho(null);
        },

        // El ancho medido, al motor — y NO escribiéndoselo (LDT-52).
        //
        // Esta pieza es publicable: el consumidor la copia con
        // `vendor:publish --tag=zygma-tables-chrome` y la edita. Hasta aquí subía
        // por el DOM hasta el `<table>` del motor y le escribía ahí la variable,
        // que además lee el servidor: `calcularDesplazamientos()` la mete en un
        // `calc()` para el `left` de las columnas fijadas. O sea un lazo que
        // salía del cromo, cruzaba el DOM y volvía a PHP por una vía que ningún
        // contrato declaraba, y que al dejar de encontrar el nodo **no falla:
        // deja de aplicar en silencio** y las fijadas se desplazan mal.
        //
        // El evento burbujea y no va por `window` a propósito: con dos tablas en
        // la misma pantalla —`/dos-tablas`— uno global las movería a las dos.
        // Burbujeando, muere en la caja de su propia tabla.
        publicarAncho(ancho) {
            this.$root.dispatchEvent(new CustomEvent('zygma-table-acciones', {
                detail: { ancho },
                bubbles: true,
            }));
        },

        // En reposo la columna sólo guarda el hueco del interruptor. Al abrir
        // crece hasta caber el grupo y desplaza los datos a la derecha, y al
        // cerrar los devuelve.
        //
        // El ancho es de la columna y no de la celda —en una tabla no existe el
        // ancho por fila—, así que se recolocan todas a la vez. Con una sola
        // fila abierta cada vez, se lee como que la tabla hace hueco para lo
        // que estás mirando.
        // Ojo: aquí se usa `$root` y no `$el`. Dentro de un método llamado
        // desde el `@click` de un hijo, Alpine reevalúa `$el` como el elemento
        // del handler —el botón—, no como el del `x-data`. Con `$el` el
        // disparador medía cero, el hueco también, y la columna se quedaba 32px
        // corta recortando el último icono.
        ensanchar() {
            const grupo = this.$refs.grupo;
            // La celda sí se busca por el DOM: es el contenedor DENTRO del que
            // vive esta pieza y lo que se le pregunta es su propio relleno, no
            // se le escribe nada. Lo que no se hace es subir hasta el `<table>`.
            const celda = this.$root.closest('th, td');
            if (! grupo || ! celda) return;

            // Se suman las piezas, no el ancho de la celda. La celda en reposo
            // mide lo que pide la cabecera —«Acciones» es más ancho que un
            // botón—, así que sumarle el grupo dejaba ese sobrante duplicado:
            // 40px de hueco entre el último icono y los datos.
            // Relleno **y bordes**: la piel a sangre separa las celdas con un
            // filete, y con `border-box` ese píxel sale del espacio del
            // contenido. Sin contarlo, el grupo se quedaba 1px corto.
            const cs = getComputedStyle(celda);
            const relleno = parseFloat(cs.paddingLeft) + parseFloat(cs.paddingRight)
                + parseFloat(cs.borderLeftWidth) + parseFloat(cs.borderRightWidth);
            // Medidas fraccionarias y no `offsetWidth`: éste redondea, y con
            // paddings a medio píxel el total se queda corto y recorta.
            const disparador = this.$root.querySelector('button')?.getBoundingClientRect().width ?? 0;
            const hueco = parseFloat(getComputedStyle(this.$root).columnGap) || 0;

            // Se suman las piezas del grupo en vez de medirlo: mientras la
            // columna no ha crecido, el grupo está comprimido por la celda, y
            // medirlo así se calcula a sí mismo estrecho y se queda estrecho.
            const gs = getComputedStyle(grupo);
            const huecoGrupo = parseFloat(gs.columnGap) || 0;
            const piezas = [...grupo.children].filter(h => getComputedStyle(h).display !== 'none');
            const anchoGrupo = piezas.reduce((total, h) => total + h.getBoundingClientRect().width, 0)
                + Math.max(0, piezas.length - 1) * huecoGrupo
                + parseFloat(gs.paddingRight);

            // El tope del grupo es este mismo número y no una constante: estaba
            // escrito a mano para tres botones —28×3 + 4×2 + 12 = 6.5rem—, así
            // que la cuarta acción se recortaba en silencio. Ahora sale de lo
            // que hay dentro, sean tres o seis.
            this.ancho = Math.ceil(anchoGrupo);

            const necesario = Math.ceil(relleno + disparador + hueco + anchoGrupo);

            // Nunca por debajo del reposo: encogerse al abrir sería el peor de
            // los movimientos posibles.
            this.publicarAncho(Math.max(necesario, celda.offsetWidth));
        },
    }"
    x-id="['fila']"
    @zygma-table-fila.window="if ($event.detail !== $id('fila')) cerrar()"
    @keydown.escape.window="cerrar()"
    @click.outside="cerrar()"
    data-acciones="{{ $modo }}"
    {{-- Sin `justify-*`: lo pone el CSS leyendo el `align` que la celda ya
         lleva como `text-center` o `text-right`. Pasarlo como prop obligaría a
         que cada vista lo repitiera, y la vista no tiene el header a mano
         dentro del bloque `@cell`. --}}
    class="zygma-table-acciones relative flex items-center gap-1"
>
    @if ($modo === 'menu' || $modo === 'grid')
        {{-- El mismo desplegable que las acciones masivas, y por la misma razón:
             se teletransporta a `#app-root`, así que ni el `overflow` del cuerpo
             de la tabla lo recorta ni las celdas de las filas siguientes lo
             tapan. Con un `absolute` propio quedaba por debajo —comprobado:
             `elementFromPoint` sobre el menú devolvía un `<td>`— y encima
             recortado por `.zygma-table-scroll`. --}}
        <x-ui.table.dropdown :width="$modo === 'grid' ? 172 : 200" :label="__('zygma-tables::table.actions.more')">
            <x-slot:trigger>
                <button
                    type="button"
                    @click="toggle($el)"
                    aria-haspopup="menu"
                    :aria-expanded="open.toString()"
                    x-tooltip="{{ __('zygma-tables::table.actions.more') }}"
                    :aria-label="@js(__('zygma-tables::table.actions.more'))"
                    class="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-lg text-content-muted transition-colors duration-100 hover:bg-panel-alt hover:text-content"
                    :class="open && 'bg-panel-alt text-content'"
                >
                    @svg('lucide-ellipsis-vertical', 'size-4')
                    <span class="zygma-table-rotulo-pie" aria-hidden="true">{{ __('zygma-tables::table.actions.more') }}</span>
                </button>
            </x-slot:trigger>

            {{-- Tres por fila: con cuatro, los cuadros piden más ancho del que
                 un menú de fila debería ocupar; con dos, ocho acciones hacen
                 cuatro filas y vuelve a ser la lista que la cuadrícula evita. --}}
            <div data-panel-acciones="{{ $modo }}" @class([
                'p-1',
                'flex flex-col gap-0.5' => $modo === 'menu',
                'grid grid-cols-3 gap-1' => $modo === 'grid',
            ])>
                @include('zygma-tables::components.ui.table._acciones-lista')
            </div>
        </x-ui.table.dropdown>
    @else
    {{-- El disparador, quieto. Es un interruptor: se pulsa en el mismo sitio
         para abrir y para cerrar, y un interruptor que se mueve al accionarlo
         obliga a perseguirlo con el segundo clic. Lo que cambia es su estado,
         no su posición. --}}
    @if ($modo !== 'inline')
    <button
        type="button"
        @click="abierto ? cerrar() : abrir()"
        :aria-expanded="abierto.toString()"
        :aria-label="abierto ? @js(__('zygma-tables::table.actions.close')) : @js(__('zygma-tables::table.actions.more'))"
        x-tooltip="{{ __('zygma-tables::table.actions.more') }}"
        class="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-lg text-content-muted transition-colors duration-100 hover:bg-panel-alt hover:text-content"
        :class="abierto && 'bg-panel-alt text-content'"
    >
        @svg('lucide-ellipsis-vertical', 'size-4')
        <span class="zygma-table-rotulo-pie" aria-hidden="true">{{ __('zygma-tables::table.actions.more') }}</span>
    </button>
    @endif

    {{-- Los tres huecos reservados, a la derecha del interruptor. Cada icono
         pasa de ancho cero a su medida, escalonados, así que el despliegue se
         lee como un desdoblado y no como tres cosas que aparecen a la vez.

         El `pe-3` es la separación con la primera columna de datos: sin él, el
         último icono queda pegado al SKU y los 16px del `px-4` de la celda no
         bastan para separar dos grupos.

         El ancho es el del contenido y ni un píxel más —tres botones de 28, dos
         huecos de 4 y esos 12—: es lo que la columna pide prestado al abrirse,
         así que cada píxel de más es un empujón de más. --}}
    {{-- El mismo grupo de botones para los tres modos: lo que cambia es el
         envoltorio, no las acciones. Duplicar el markup por modo daría tres
         sitios donde arreglar el próximo fallo de una acción. --}}
    <div
        @if ($modo === 'reveal')
            x-ref="grupo"
            class="flex items-center gap-1 overflow-hidden transition-[max-width] duration-300 ease-out"
            :class="abierto && 'pe-3'"
            :style="{ maxWidth: (abierto ? ancho : 0) + 'px' }"
            :aria-hidden="(! abierto).toString()"
        @else
            class="flex items-center gap-1"
        @endif
    >
        @include('zygma-tables::components.ui.table._acciones-lista')
        @endif
</div>
</div>
