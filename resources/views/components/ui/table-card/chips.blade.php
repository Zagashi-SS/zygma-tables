{{--
    La fila de chapas: qué está filtrado ahora mismo, y cómo quitarlo.

    Es lo que el panel de filtros no puede decir, porque se cierra: con el panel
    plegado, el único rastro de que la tabla está acotada era un punto en el
    botón. Aquí cada filtro puesto se nombra con su valor —«Estado: Inactivos»—
    y se quita desde la propia chapa, sin abrir nada.

    **Cada chapa dice campo y valor, no sólo el campo.** «Estado ×» obliga a
    abrir el panel para saber en qué estado estás; «Estado: Inactivos ×» ya lo
    dice, que es la mitad del valor de este control.

    La franja desaparece entera cuando no hay nada filtrado: una fila vacía
    permanente enseña un hueco que no significa nada y desplaza la tabla hacia
    abajo sin motivo.
--}}
@props(['show' => true])

@if ($show)
    <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-2.5">
        {{ $slot }}
    </div>
@endif
