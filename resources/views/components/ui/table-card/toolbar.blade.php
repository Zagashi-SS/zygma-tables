{{--
    La franja de controles, dentro de la card (variante «Cerrada»).

    Mismo reparto que `<x-ui.table.toolbar>` —lo que busca y acota a la
    izquierda, lo que actúa a la derecha— pero sin caja propia ni margen: aquí
    es la primera franja de la card y su único borde es el de abajo.

    El botón de filtros vive aquí y no en la fila de chapas porque es un
    interruptor de vista, no un filtro puesto: enciende y apaga el panel, y su
    estado se lee por el chevron. Lo que hay filtrado se lee en las chapas.
--}}
@props(['active' => 0])

<div class="zygma-table-barra flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
    <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
        {{ $slot }}
    </div>

    <div class="flex min-w-0 flex-wrap items-center gap-2">
        {{ $actions ?? '' }}
    </div>
</div>
