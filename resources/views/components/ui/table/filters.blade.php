{{--
    Panel de filtros plegable.

    `active` es `activeFilterCount()`: gobierna el contador de la cabecera y la
    aparición del botón de limpiar. Contarlos aquí y no en cada vista evita el
    `@php $activeCount = (int) (bool) $filterX; @endphp` que deja de ser cierto
    en cuanto se añade el segundo filtro.

    El slot son los campos. El paquete no los pinta: un `multiple` o un
    `searchable` es un atributo del control, no una subclase de filtro.
--}}
@props(['active' => 0])

<div
    x-show="showFilters"
    x-transition:enter="transition ease-out duration-150"
    x-transition:enter-start="opacity-0 -translate-y-2"
    x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:leave="transition ease-in duration-100"
    x-transition:leave-start="opacity-100 translate-y-0"
    x-transition:leave-end="opacity-0 -translate-y-2"
    x-cloak
    class="mb-4 overflow-hidden rounded-lg border border-line bg-panel shadow-sm"
>
    {{-- Cabecera --}}
    <div class="zygma-table-filtros flex items-center justify-between border-b border-line bg-panel-alt px-4 py-2.5">
        <div class="flex items-center gap-2 text-sm font-medium text-content-muted">
            @svg('lucide-sliders-horizontal', 'size-3.5')
            {{ __('zygma-tables::table.filters') }}
        </div>
        @if ($active)
            <span class="inline-flex items-center rounded-full bg-primary-100 px-2 py-0.5 text-xs font-medium text-primary-700 dark:bg-primary-950 dark:text-primary-300">
                {{ $active }} {{ trans_choice('zygma-tables::table.active', $active) }}
            </span>
        @endif
    </div>

    {{-- Campos --}}
    <div class="flex flex-wrap items-end gap-3 p-4">
        {{ $slot }}

        @if ($active)
            {{-- El `h-5` del icono es lo que alinea este botón con los selects:
                 ellos miden `py-2` + una línea de texto (20px), y sin esto el
                 botón quedaba seis píxeles más bajo que el resto de la fila. --}}
            <div class="group relative self-end">
                <button
                    type="button"
                    wire:click="clearFilters"
                    class="flex h-8 cursor-pointer items-center justify-center rounded-lg border border-red-200 bg-red-50 px-2.5 text-red-600 transition-colors hover:border-red-300 hover:bg-red-100 dark:border-red-800 dark:bg-red-950 dark:text-red-400 dark:hover:border-red-700 dark:hover:bg-red-900"
                >
                    <span class="flex h-5 items-center">@svg('lucide-rotate-ccw', 'size-3.5')</span>
                </button>
                <div class="pointer-events-none absolute bottom-full left-1/2 mb-2 -translate-x-1/2 whitespace-nowrap rounded-md bg-gray-800 px-2 py-1 text-xs text-white opacity-0 transition-opacity duration-150 group-hover:opacity-100 dark:bg-dark-600">
                    {{ __('zygma-tables::table.clear') }}
                </div>
            </div>
        @endif
    </div>
</div>
