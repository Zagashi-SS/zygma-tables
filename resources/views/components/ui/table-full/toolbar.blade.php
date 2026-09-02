{{--
    Variante «full»: la franja de controles, a sangre.

    Cada control es una celda de altura completa separada por un filete: el
    buscador pega contra la barra lateral y el botón de acción contra el borde
    opuesto, sin margen que los despegue. Los controles pierden su caja propia
    porque la celda ya es su caja.


    Los 48px son los mismos del rastro y del pie. Tres bandas iguales encima de
    una rejilla de filas iguales es lo que hace que la vista se lea como una
    sola pieza; una banda más alta que las otras se lee como un añadido.
--}}
@props([
    'filters' => false,
    'active' => 0,
])

<div class="flex h-12 shrink-0 items-stretch border-b border-line bg-canvas">

    {{-- Búsqueda: la celda es el campo. --}}
    <div class="relative flex w-64 shrink-0 items-center border-r border-line">
        @svg('lucide-search', 'pointer-events-none absolute left-3.5 size-3.5 text-content-subtle')
        <input
            wire:model.live.debounce.400ms="search"
            type="search"
            placeholder="{{ __('zygma-tables::table.search') }}"
            class="size-full border-0 bg-transparent pl-10 pr-3 text-sm text-content placeholder-content-subtle focus:bg-panel-alt/40 focus:outline-none"
        />
    </div>

    {{-- El ámbito es una celda más y no algo metido dentro del campo: en esta
         piel la división la marca el filete, y un control con caja propia
         dentro de otra celda se lee como algo pegado encima. --}}
    @if ($this->hasScopedSearch())
        <x-ui.table.search-scope :options="$this->searchScopeOptions()" :selected="$this->searchIn" bare />
    @endif

    @if ($filters)
        <button
            type="button"
            @click="showFilters = !showFilters"
            :class="showFilters || @js($active > 0)
                ? 'bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400'
                : 'text-content-muted hover:bg-panel-alt hover:text-content'"
            class="flex shrink-0 cursor-pointer items-center gap-1.5 border-r border-line px-3.5 text-sm transition-colors"
        >
            @svg('lucide-sliders-horizontal', 'size-4')
            {{ __('zygma-tables::table.filters') }}
            @if ($active)
                <span class="flex size-1.5 rounded-full bg-primary-500"></span>
            @endif
        </button>
    @endif

    {{ $columns ?? '' }}

    {{-- La única celda que encoge: su rótulo se recorta antes que se recorte el
         botón de crear contra el borde derecho (LDT-20). --}}
    @isset($status)
        <div class="flex min-w-0 items-center border-r border-line px-3.5">{{ $status }}</div>
    @endisset

    @isset($sort)
        <div class="flex shrink-0 items-center px-3.5 empty:hidden">{{ $sort }}</div>
    @endisset

    <div class="flex-1"></div>

    {{-- Selección y acciones masivas van a la derecha, pegadas al botón de
         crear: los controles de la izquierda acotan lo que se ve, y estos
         actúan sobre lo que ya está en pantalla. --}}
    <div class="flex shrink-0 items-stretch border-l border-line">
        {{ $bulk ?? '' }}

        {{ $slot }}
    </div>
</div>

{{-- El aviso del ámbito, bajo la franja: mismo sitio que en la piel estándar,
     con el filete que separa las bandas de esta. --}}
@if ($this->hasScopedSearch())
    <x-ui.table.search-notice :options="$this->searchScopeOptions()" :selected="$this->searchIn" bare />
@endif
