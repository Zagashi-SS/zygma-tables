{{--
    La lista de acciones de una fila, sin envoltorio.

    Vive aparte porque la pintan dos sitios —el grupo en línea y el menú
    desplegable— y duplicarla daría dos lugares donde arreglar el próximo fallo
    de una acción. Cómo se ve cada botón lo decide `<x-ui.table.action>`, que
    lee el modo por `@aware`.
--}}
    {{-- El chinche va primero y es el mismo icono que el de las cabeceras:
         una idea sola —«no lo pierdas de vista»— aplicada a una columna o a
         una fila. No cierra el grupo al pulsarlo: fijar es reversible y lo
         normal es querer soltarlo enseguida si te equivocaste de fila. --}}
    @if ($pinnable)
        <x-ui.table.action
            {{-- Siempre `pin`, como en las cabeceras: un chinche tachado
                 en reposo se lee como «no fijada», que es lo contrario. Lo
                 que dice el estado es el color; la acción, el rótulo. --}}
            icon="lucide-pin"
            :label="__($filaFijada ? 'table.unpin_row' : 'table.pin_row')"
            wire:click="togglePinnedRow({{ $id }})"
            @class(['text-primary-600 dark:text-primary-400' => $filaFijada])
        />
    @endif

    {{-- Editar primero y borrar al final, y el orden importa: el grupo se
         despliega de izquierda a derecha, así que el primer botón es el que
         recibe el clic apresurado y el primer foco de teclado. Lo
         destructivo no puede estar ahí. Restaurar va junto a borrar porque
         son excluyentes —una fila está viva o en la papelera— y así el
         hueco de la derecha significa siempre lo mismo. --}}
    @if ($puedeEditar)
        <x-ui.table.action
            icon="lucide-pencil"
            :label="__('zygma-tables::table.tooltips.edit', ['model' => $model])"
            :href="route($editRoute, $row)"
        />
    @endif

    {{-- Lo que el módulo añada, entre editar y lo destructivo: así la
         posición de las dos corrientes no cambia de una tabla a otra por
         muchas acciones propias que se declaren.

         Se comprueba el contenido en PHP y no con `empty:hidden`: Blade
         deja saltos de línea dentro, así que el div nunca está `:empty` y
         se quedaba como un elemento de ancho cero que igual consumía su
         hueco de 4px. --}}
    @if (trim($slot->toHtml()) !== '')
        <div @click="cerrar()" class="flex items-center gap-1">
            {{ $slot }}
        </div>
    @endif

    @if ($puedeRestaurar)
        <x-ui.table.action
            icon="lucide-rotate-ccw"
            :label="__('zygma-tables::table.tooltips.restore', ['model' => $model])"
            wire:click="confirmRestore({{ $id }})"
            @click="cerrar()"
            class="hover:bg-success/10 hover:text-success"
        />
    @endif

    @if ($puedeBorrar)
        <x-ui.table.action
            icon="lucide-trash-2"
            danger
            :label="__('zygma-tables::table.tooltips.delete', ['model' => $model])"
            wire:click="confirmDelete({{ $id }})"
            @click="cerrar()"
        />
    @endif
