{{--
    La mitad izquierda del control de selección: seleccionar la tabla entera.

    Se monta desde `<x-ui.table.selection>`, que es quien lo pega con el menú de
    masivas; suelto no tiene sentido, porque redondea sólo por la izquierda y
    deja el canto derecho abierto para el filete que los une.

    Marcar las 25 filas de la página es la casilla de la cabecera; esto es lo
    otro: los 300 registros que cumplen la búsqueda y los filtros de ahora, sin
    pasar por trece páginas. Por eso dice el número — «todo» no compromete a
    nada, «300» sí.

    Un solo botón para las dos direcciones: mientras quede algo por seleccionar
    ofrece seleccionarlo, y cuando ya está todo dentro ofrece soltarlo.

    Sólo el icono, con el texto en el tooltip. Va pegado al menú de masivas y al
    botón de crear, y una etiqueta larga ahí desplaza el botón que el usuario
    busca por su posición; cuántas filas hay elegidas lo dice el conteo que
    `selection` pinta delante del grupo.
--}}
@props([
    'count' => 0,
    'total' => 0,
    'selectingAll' => false,
    'dense' => false,
    'bare' => false,
])

@php
    // Con «todo lo que coincide» ya no hay nada más que seleccionar; el botón
    // pasa a ser el de deshacer.
    $todo = $selectingAll || ($total > 0 && $count >= $total);

    $etiqueta = $todo
        ? __('zygma-tables::table.select_none')
        : __('zygma-tables::table.select_all', ['count' => number_format($total)]);
@endphp

<button
    type="button"
    title="{{ $etiqueta }}"
    aria-label="{{ $etiqueta }}"
    wire:click="{{ $todo ? 'clearSelection' : 'selectAllMatching' }}"
    @disabled($total === 0)
    @class([
        'shrink-0 items-center justify-center gap-1.5 text-sm transition-colors',
        'cursor-pointer' => $total > 0,
        'cursor-not-allowed text-content-subtle' => $total === 0,
        'flex h-full border-r border-line px-3.5' => $bare,
        // Sin borde derecho: el filete que parte el control es el borde
        // izquierdo del menú de masivas, y dos bordes contiguos pintan 2px.
        'inline-flex border border-r-0 border-line bg-panel' => ! $bare,
        // Cuadrado y a la altura exacta de los botones con etiqueta: sin texto
        // que lo estire, el padding solo lo dejaba 4px más bajo que sus vecinos.
        'size-7 rounded-l-md' => ! $bare && $dense,
        'size-8 rounded-l-lg' => ! $bare && ! $dense,
        'text-primary-600 dark:text-primary-400' => $total > 0 && $todo,
        'text-content-muted hover:bg-panel-alt hover:text-content' => $total > 0 && ! $todo,
    ])
>
    @svg($todo ? 'lucide-square-x' : 'lucide-square-check', $bare ? 'size-4' : 'size-3.5 stroke-[1.5]')

</button>
