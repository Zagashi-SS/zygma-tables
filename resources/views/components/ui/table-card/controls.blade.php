{{--
    La barra de la piel card ya armada: buscador, botón de filtros, chapas y
    panel, sacados de lo que el componente declara (LDT-114).

    Cada vista los escribía a mano: el mismo buscador y el mismo botón copiados
    en las seis tablas card de la app de origen, y las chapas armadas en un bloque de
    PHP por tabla. (Ese bloque no se nombra aquí con su directiva: Blade
    aparta los bloques de PHP antes de quitar los comentarios, y nombrarlo
    dentro de uno se come el bloque de verdad.)
    Donde nadie las escribió, un filtro puesto no dejaba chapa. Aquí todo sale
    de `hasSearch()`, `tableFilters()`, `activeFilterChips()` y
    `activeFilterCount()`, así que un filtro declarado ya tiene su control y su
    chapa sin tocar la vista.

    Lo propio de cada tabla —el selector de universo, el orden, las acciones—
    entra por el slot, detrás del botón de filtros, y por `actions`, igual que
    en `toolbar`. Las tres franjas sueltas siguen ahí para quien prefiera
    componerlas a mano.

    No abre su propio `x-data`: el panel se abre con el `showFilters` del
    ancestro, como `filters` desde siempre. Envolver las tres franjas en un
    `<div>` haría que dejaran de ser hijas directas de la card, y el CSS de
    las pieles las busca ahí.
--}}
@php
    $filtros = $this->tableFilters();
    $activos = $this->activeFilterCount();
    $chapas = $this->activeFilterChips();
@endphp

<x-ui.table-card.toolbar>
    @if ($this->hasSearch())
        <div class="zygma-table-buscador relative w-64">
            @svg('lucide-search', 'pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 stroke-[1.5] text-content-subtle')
            <input
                type="search"
                wire:model.live.debounce.400ms="search"
                placeholder="{{ __('zygma-tables::table.search') }}"
                aria-label="{{ __('zygma-tables::table.search') }}"
                class="h-8 w-full rounded-lg border border-line bg-panel pl-9 pr-3 text-sm text-content transition-colors placeholder:text-content-subtle hover:border-primary-400 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500"
            >
        </div>
    @endif

    {{-- Sin filtros declarados no hay panel que abrir, y un botón que no hace
         nada es peor que ninguno. --}}
    @if ($filtros !== [])
        <button
            type="button"
            x-on:click="showFilters = ! showFilters"
            x-bind:aria-expanded="showFilters"
            class="zygma-table-accion relative inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-sm transition-colors"
            :class="showFilters
                ? 'border-primary-500 bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400'
                : 'border-line bg-panel text-content hover:bg-panel-alt'"
        >
            <x-ui.table.hint :text="__('zygma-tables::table.filters_hint')" />
            @svg('lucide-sliders-horizontal', 'size-3.5 stroke-[1.5]')
            <span class="zygma-table-rotulo-boton">{{ __('zygma-tables::table.filters') }}</span>

            {{-- El punto dice que hay filtros puestos aunque el panel esté
                 cerrado; cuáles, lo dicen las chapas. --}}
            @if ($activos)
                <span class="size-1.5 rounded-full bg-primary-500"></span>
            @endif

            @svg('lucide-chevron-down', 'size-3.5 opacity-60 transition-transform', ['x-bind:class' => "showFilters && 'rotate-180'"])
        </button>
    @endif

    {{ $slot }}

    <x-slot:actions>
        {{ $actions ?? '' }}
    </x-slot:actions>
</x-ui.table-card.toolbar>

<x-ui.table-card.chips :show="$chapas !== []">
    @foreach ($chapas as $chapa)
        <x-ui.table-card.chip
            :label="$chapa['label']"
            :value="$chapa['value']"
            wire:click="clearFilter('{{ $chapa['property'] }}')"
        />
    @endforeach
</x-ui.table-card.chips>

@if ($filtros !== [])
    <x-ui.table-card.filters>
        @foreach ($filtros as $filtro)
            <x-ui.table.filter :filter="$filtro" />
        @endforeach
    </x-ui.table-card.filters>
@endif
