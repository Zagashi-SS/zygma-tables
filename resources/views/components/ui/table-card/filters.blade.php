{{--
    El panel de filtros, como franja de la card (variante «Cerrada»).

    Se despliega bajo la fila de chapas y empuja la tabla hacia abajo, sin caja
    propia: el borde de arriba lo pone la franja anterior y éste pone el suyo
    abajo.

    El fondo es `panel-alt`, un punto por encima del de la card: es lo que
    separa «los controles» de «los datos» sin gastar otro filete, y el mismo
    tono que ya usan las cabeceras de la tabla.
--}}
<div
    x-show="showFilters"
    x-transition:enter="transition ease-out duration-150"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-cloak
    {{-- `zygma-table-filtros` es el asidero para quien quiera vestir esta franja
         desde fuera. Existe porque un consumidor la enganchaba por `[x-show]`,
         que
         es un detalle de implementación: el día que el despliegue cambie de
         directiva, ese selector deja de casar y el síntoma es mudo —el panel no
         desaparece ni descuadra, sólo se ve un poco más plano—. --}}
    class="zygma-table-filtros flex flex-wrap items-end gap-4 border-b border-line bg-panel-alt/40 px-4 py-4"
>
    {{ $slot }}
</div>
