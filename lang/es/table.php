<?php

return [
    'region' => 'Tabla de datos · se desplaza en horizontal',
    'card' => [
        'expand' => 'Ver el detalle de :row',
    ],
    'group' => [
        'label' => 'Agrupar',
        'hint' => 'Juntar las filas por un atributo',
        'none' => 'Sin agrupar',
        'empty' => 'Sin asignar',
        'select' => 'Seleccionar el grupo :group',
        'count' => '{1} :count fila|[2,*] :count filas',
    ],
    'chips' => [
        'range' => ':min – :max',
        'from' => 'desde :min',
        'to' => 'hasta :max',
    ],

    'actions' => [
        'edit' => 'Editar',
        'delete' => 'Eliminar',
        'restore' => 'Restaurar',
        'more' => 'Acciones',
        'close' => 'Cerrar acciones',
    ],
    'tooltips' => [
        'edit' => 'Editar :model',
        'delete' => 'Eliminar :model',
        'restore' => 'Restaurar :model',
    ],
    'dialog' => [
        'delete' => [
            'title' => '¿Eliminar :model?',
            'description' => 'Esta acción no se puede deshacer.',
            'confirm' => 'Sí, eliminar',
        ],
        'restore' => [
            'title' => '¿Restaurar :model?',
            'description' => 'El registro volverá a estar activo.',
            'confirm' => 'Sí, restaurar',
        ],
        'cancel' => 'Cancelar',
    ],
    // «Añadir» y no «Nuevo»: el rótulo interpola el nombre del modelo y el
    // adjetivo tendría que concordar con su género — «Nuevo cuenta», «Nuevo
    // orden»—. Un verbo no concuerda con nada, así que sirve para los dos sin
    // que el paquete tenga que saber el género de una palabra que no es suya
    // (LDT-41).
    'new' => 'Añadir :model',
    'scope' => [
        'all' => 'Todas',
        'title' => 'Buscar en',
        'reset' => 'Buscar en todas',
        'searching_in' => 'Buscando en',
        'and' => ' y ',
        'tooltip' => 'Acotar la búsqueda a ciertas columnas',
        'narrowed' => ':count columna|:count columnas',
    ],
    'pin' => 'Fijar',
    // Las filas hijas (LDT-55). El rótulo lleva la identidad de la fila
    // para que veinte filas no den veinte «Desplegar» iguales.
    'toggle_children' => 'Desplegar las filas de :row',
    'no_children' => 'No tiene filas que desplegar.',
    'children' => 'Desplegar filas',

    // La edición en línea (LDT-69): la fila se borró o salió del alcance
    // entre pintar la celda y confirmarla.
    'cell_row_gone' => 'Esta fila ya no está en la tabla. Recarga para ver los datos de ahora.',

    'unpin_row' => 'Soltar',
    'unpin' => 'Soltar',
    'search' => 'Buscar...',
    'empty_trashed_title' => 'La papelera está vacía',
    'empty_trashed' => 'No hay registros eliminados. Los que borres aparecerán aquí y podrás restaurarlos.',
    'empty_trashed_back' => 'Ver los activos',
    'empty_narrowed_title' => 'Ningún registro coincide',
    'empty_narrowed_search' => 'Nada coincide con «:search». Prueba con menos letras o revisa la ortografía.',
    'empty_narrowed_filters' => 'Un filtro deja fuera todo lo que hay.|:count filtros dejan fuera todo lo que hay.',
    'empty_narrowed_both' => 'Nada coincide con «:search» dentro de los filtros aplicados.',
    'empty_reset' => 'Quitar búsqueda y filtros',
    'empty' => 'No hay registros que mostrar.',
    'records' => 'registros',
    'page_of' => 'Página :current de :last',
    'first_page' => 'Primera página',
    'last_page' => 'Última página',
    'status_label' => 'Estado del registro',
    'of' => 'de',
    'sorted_by' => 'Ordenado por',
    'sort_asc' => 'de menor a mayor',
    'sort_desc' => 'de mayor a menor',
    'sort_hint' => 'Clic para ordenar; Mayús+clic para añadir a la ordenación',
    'sort_priority' => 'prioridad :position',
    'sort_then' => 'luego',
    'sort_remove' => 'Quitar :column de la ordenación',
    'sort_reset' => 'Quitar orden',
    'reset_view' => 'Restablecer vista',
    'reset_view_hint' => 'Vuelve a mostrar todas las columnas con su ancho original',
    'bulk' => 'Masivas',
    'bulk_hint' => 'Marca filas para poder actuar sobre ellas',
    'bulk_export' => 'Exportar',
    'bulk_actions' => 'Acciones',
    'select_all' => 'Seleccionar :count',
    'select_none' => 'Quitar selección',
    'selected' => ':count fila seleccionada|:count filas seleccionadas',
    'select_page' => 'Seleccionar las filas de esta página',
    'select_row' => 'Seleccionar esta fila',
    'resize' => 'Cambiar el ancho de :column',
    'columns' => 'Columnas',
    'columns_hint' => 'Elegir qué columnas se ven',
    'columns_reset' => 'Mostrar todas',
    'column_actions' => 'Acciones',
    'filters' => 'Filtros',
    'filters_hint' => 'Acotar lo que se ve',
    'active' => 'activo|activos',
    'clear_one' => 'Quitar el filtro :filter',
    'clear' => 'Limpiar filtros',
    'showing' => 'Mostrando',
    // El rail de facetas: los valores de un filtro con su cuenta.
    // Los dos extremos de un filtro de rango.
    'range' => [
        'min' => 'Mín',
        'max' => 'Máx',
        'min_of' => 'Desde, en :filter',
        'max_of' => 'Hasta, en :filter',
    ],
    'facets' => [
        'all' => 'Todos',
        'collapse' => 'Plegar los filtros',
        'expand' => 'Desplegar los filtros',
        'on' => ':count filtro puesto|:count filtros puestos',
        'toggle' => 'Plegar o desplegar :facet',
    ],

    // Lo que el editor de una celda no deja escribir (LDT-89).
    'editor' => [
        'max_digits' => 'Máximo :n dígitos',
        'max_chars' => 'Máximo :n caracteres',
        'digits_only' => 'Solo dígitos',
        // Copiar y pegar una celda como texto (LDT-113). Sin artículo: el
        // motor no sabe si la columna es «un banco» o «una categoría».
        'yes' => 'Sí',
        'no' => 'No',
        'paste_no_option' => '“:value” no está entre las opciones de :column.',
        'paste_not_boolean' => '“:value” no es Sí ni No.',
        // Las filas de un bloque pegado que no cupieron (LDT-118). Con dos
        // puntos y la cifra al final, para no tener que elegir singular o plural.
        'paste_rows_left' => 'Filas que no cupieron: :n',
    ],

    // Cómo se lee una fecha editable cuando no se edita (LDT-99), en el
    // formato de `date()`. El editor recibe siempre ISO.
    'date_format' => 'd/m/Y',
];
