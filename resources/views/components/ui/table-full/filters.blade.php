{{--
    Variante «full»: los filtros en su propia franja, entre los controles y los
    datos. No es un panel flotante: se abre empujando la tabla hacia abajo, y
    como la tabla tiene su propio scroll, lo que se acorta es el área de datos y
    no la página.
--}}
@props(['active' => 0])

<div
    x-show="showFilters"
    x-transition:enter="transition ease-out duration-150"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-cloak
    class="zygma-table-filtros flex shrink-0 flex-wrap items-end gap-3 border-b border-line bg-panel-alt/40 px-4 py-3"
>
    {{ $slot }}

    @if ($active)
        <button
            type="button"
            wire:click="clearFilters"
            class="flex cursor-pointer items-center gap-1.5 self-end rounded-md px-2.5 py-2 text-sm text-content-muted transition-colors hover:bg-panel hover:text-content"
        >
            <span class="flex h-5 items-center">@svg('lucide-rotate-ccw', 'size-3.5')</span>
            {{ __('zygma-tables::table.clear') }}
        </button>
    @endif
</div>
