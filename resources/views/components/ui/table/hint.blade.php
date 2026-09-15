{{--
    La pista de un botón del cromo: qué hace, en un tooltip, y sólo mientras la
    barra está apilada.

    Es una capa aparte y no el `x-tooltip` del propio botón porque ese tooltip
    se monta al cargar la página y su contenido es texto crudo, no una
    expresión que pueda mirar el ancho: puesto en el botón, se dispararía
    también en escritorio, donde el rótulo ya está a la vista y la pista sólo
    repetiría lo que se lee.

    La capa sí se apaga por ancho —`display: none` fuera del corte móvil—, y un
    elemento que no se dibuja no recibe el ratón, así que el tooltip no llega a
    existir hasta que el rótulo del botón deja de leerse.

    Cubre el botón entero y es hijo suyo, así que el click sigue llegando al
    botón. Va vacía y `aria-hidden`: el nombre accesible lo pone el rótulo, que
    se recorta pero nunca se borra.
--}}
@props(['text'])

<span class="zygma-table-pista" aria-hidden="true" x-tooltip="{{ $text }}"></span>
