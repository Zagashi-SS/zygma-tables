{{--
    Subvariante «full B»: los filtros en una sola fila.

    Sin etiqueta encima de cada control: los placeholders ya dicen de qué va
    cada uno —«Todas las categorías»— y apilar rótulo y campo obligaba a la
    franja a medir el doble para no decir nada nuevo. El rótulo de la fila,
    «Filtros:», nombra el conjunto una sola vez.
--}}
@props(['active' => 0])

<div
    x-show="showFilters"
    x-transition:enter="transition ease-out duration-150"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-cloak
    {{-- `pl-10`: pone el icono de la fila en la misma vertical que la lupa del
         buscador de arriba. Y `gap-2`, no `gap-3`: los selects son un grupo,
         así que van más juntos entre sí que respecto al rótulo. --}}
    class="flex shrink-0 flex-wrap items-center gap-2 border-b border-line bg-panel-alt/40 py-2.5 pl-10 pr-4"
>
    <span class="mr-1 flex shrink-0 items-center gap-1.5 text-sm text-content-muted">
        @svg('lucide-sliders-horizontal', 'size-3.5')
        {{ __('zygma-tables::table.filters') }}:
    </span>

    {{ $slot }}

    @if ($active)
        <button
            type="button"
            wire:click="clearFilters"
            class="flex cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-sm text-content-muted transition-colors hover:bg-panel hover:text-content"
        >
            @svg('lucide-rotate-ccw', 'size-3.5')
            {{ __('zygma-tables::table.clear') }}
        </button>
    @endif
</div>
