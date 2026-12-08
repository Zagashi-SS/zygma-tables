{{--
    Subvariante «full B»: los controles vuelven a tener caja y la fila pierde
    todos los filetes.

    La división la marca la forma del control, no una línea: un campo con borde
    y un botón con borde ya se leen como piezas separadas, y añadirles filetes
    encima cuenta dos veces lo mismo. Es la barra de la vista de página sobre
    una tabla a sangre.

    El buscador arranca en `pl-7`, la misma vertical del rastro de arriba.
--}}
@props([
    'filters' => false,
    'active' => 0,
])

<div class="flex h-12 shrink-0 items-center gap-2 border-b border-line bg-canvas pl-7 pr-4">

    {{-- Aquí el buscador sí tiene caja, así que el ámbito es la mitad derecha de
         un control partido, como en la piel estándar. --}}
    @php $conAmbito = $this->hasScopedSearch(); @endphp

    @if ($this->hasSearch())
        <div class="flex shrink-0 items-center">
            <div @class(['relative', 'w-72' => ! $conAmbito, 'w-60' => $conAmbito])>
                @svg('lucide-search', 'pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-content-subtle')
                <input
                    wire:model.live.debounce.400ms="search"
                    type="search"
                    placeholder="{{ __('zygma-tables::table.search') }}"
                    @class([
                        'h-7 w-full border border-line bg-panel pl-9 pr-3 text-[13px] text-content placeholder-content-subtle transition-colors hover:border-primary-400 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500',
                        'rounded-md' => ! $conAmbito,
                        'rounded-l-md border-r-0' => $conAmbito,
                    ])
                />
            </div>

            @if ($conAmbito)
                <x-ui.table.search-scope :options="$this->searchScopeOptions()" :selected="$this->searchIn" dense />
            @endif
        </div>
    @endif

    @if ($filters)
        <button
            type="button"
            @click="showFilters = !showFilters"
            :class="showFilters || @js($active > 0)
                ? 'border-primary-500 bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400'
                : 'border-line bg-panel text-content-muted hover:bg-panel-alt hover:text-content'"
            class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1.5 rounded-md border px-2 text-[13px] transition-colors"
        >
            @svg('lucide-sliders-horizontal', 'size-3.5 stroke-[1.5]')
            {{ __('zygma-tables::table.filters') }}
            @if ($active)
                <span class="flex size-1.5 rounded-full bg-primary-500"></span>
            @endif
        </button>
    @endif

    {{ $columns ?? '' }}

    {{ $status ?? '' }}
    {{ $sort ?? '' }}

    <div class="flex-1"></div>

    {{-- Selección y acciones masivas van a la derecha, pegadas al botón de
         crear: los controles de la izquierda acotan lo que se ve, y estos
         actúan sobre lo que ya está en pantalla. --}}
    {{ $bulk ?? '' }}

    {{ $slot }}
</div>

{{-- El aviso del ámbito, bajo la franja: mismo sitio que en la piel estándar,
     con el filete que separa las bandas de esta. --}}
@if ($this->hasScopedSearch())
    <x-ui.table.search-notice :options="$this->searchScopeOptions()" :selected="$this->searchIn" bare />
@endif
