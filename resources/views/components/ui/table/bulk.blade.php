{{--
    La mitad derecha del control de selección: el menú de acciones masivas.

    Se monta desde `<x-ui.table.selection>`, que lo pega al botón de seleccionar
    todo; suelto no tiene sentido, porque redondea sólo por la derecha y su
    borde izquierdo es el filete que parte el control en dos.

    Vive en la barra y no en una franja que aparece al seleccionar: esa franja
    empujaba la tabla hacia abajo al marcar la primera fila, y una tabla que se
    mueve bajo el puntero mientras marcas casillas es justo lo que no debe
    pasar. Aquí el botón está siempre; lo que cambia es si se puede pulsar.

    Sin selección va deshabilitado en lugar de esconderse: un hueco que aparece
    y desaparece obliga a redescubrir la barra cada vez, y el botón apagado ya
    dice que primero hay que elegir filas.

    El número de filas elegidas ya no va aquí dentro (LDT-19): como insignia,
    aparecer y desaparecer ensanchaba el botón y movía al vecino. Lo pinta
    `selection` delante del grupo, donde crecer no desplaza nada.

    Las acciones se agrupan por lo que le pasa a los datos: las que sólo leen
    —exportar— arriba, las que los cambian abajo, separadas por un filete. El
    orden no es decorativo: lo irreversible queda lejos del primer clic.
--}}
@props([
    'count' => 0,
    'dense' => false,
    // Como en el selector de columnas: en la piel a sangre el control es una
    // celda de la franja, sin caja propia.
    'bare' => false,
])

@php $hay = $count > 0; @endphp

<x-ui.table.dropdown :width="232" :label="__('zygma-tables::table.bulk')">
    <x-slot:trigger>
        <button
            type="button"
            @click="toggle($el)"
            @disabled(! $hay)
            aria-haspopup="menu"
            :aria-expanded="open.toString()"
            @if (! $hay) title="{{ __('zygma-tables::table.bulk_hint') }}" @endif
            :class="open
                ? '{{ $bare ? 'bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400' : 'border-primary-500 bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400' }}'
                : '{{ $hay
                    ? ($bare ? 'text-content hover:bg-panel-alt' : 'border-line bg-panel text-content hover:bg-panel-alt')
                    : ($bare ? 'text-content-subtle' : 'border-line bg-panel text-content-subtle') }}'"
            @class([
                'items-center gap-1.5 transition-colors',
                'cursor-pointer' => $hay,
                'cursor-not-allowed' => ! $hay,
                'flex h-full shrink-0 border-r border-line px-3.5 text-sm' => $bare,
                'inline-flex border' => ! $bare,
                'h-7 rounded-r-md px-2 text-[13px]' => ! $bare && $dense,
                'h-8 rounded-r-lg px-2.5 text-sm' => ! $bare && ! $dense,
            ])
        >
            @svg('lucide-list-checks', $bare ? 'size-4' : 'size-3.5 stroke-[1.5]')
            {{-- En un span para que la barra móvil lo recorte cuando Masivas va
                 en pareja y no cabe (LDT-123). Es el nombre accesible del botón. --}}
            <span class="zygma-table-rotulo-boton">{{ __('zygma-tables::table.bulk') }}</span>

            @svg('lucide-chevron-down', 'size-3.5 opacity-60 transition-transform', ['x-bind:class' => "open && 'rotate-180'"])
        </button>
    </x-slot:trigger>

    {{-- Sobre qué se va a actuar, antes de decir qué se puede hacer: quien abre
         este menú necesita confirmar el alcance más que ver los botones. --}}
    <p class="border-b border-line px-3 py-2 text-xs text-content-muted">
        {{ trans_choice('zygma-tables::table.selected', $count, ['count' => number_format($count)]) }}
    </p>

    {{-- Los títulos van sobre el mismo fondo que la cabecera de la tabla: es el
         tono que en esta app significa «esto rotula, no se pulsa», y ahorra el
         filete que antes separaba las secciones. --}}
    <div @click="open = false">
        <p class="bg-panel-alt px-3 py-1.5 text-[0.6875rem] font-semibold uppercase tracking-wider text-content-muted">
            {{ __('zygma-tables::table.bulk_export') }}
        </p>

        <div class="py-1">{{ $export ?? '' }}</div>

        <p class="bg-panel-alt px-3 py-1.5 text-[0.6875rem] font-semibold uppercase tracking-wider text-content-muted">
            {{ __('zygma-tables::table.bulk_actions') }}
        </p>

        <div class="py-1">{{ $slot }}</div>
    </div>
</x-ui.table.dropdown>
