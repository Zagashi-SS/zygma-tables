{{--
    Barra superior de una tabla: búsqueda, botón de filtros y acciones.

    `filters` sólo se pone en tablas que tengan panel; el botón depende de un
    `x-data="{ showFilters: false }"` en el contenedor de la vista. `active` es
    lo que devuelve `activeFilterCount()` del componente, y sirve para el punto
    indicador: sin él, el usuario cierra el panel y pierde de vista que sigue
    filtrando.

    El slot son las acciones de la derecha (el botón de «nuevo», normalmente).
--}}
@props([
    'filters' => false,
    'active' => 0,
])

{{-- Dos grupos y no una fila con un hueco elástico en medio: con la barra
     llena —búsqueda, filtros, columnas, selección, estado— hay anchos donde ya
     no cabe todo, y así los controles envuelven entre ellos mientras el botón
     de la derecha se queda donde el usuario lo busca. --}}
{{-- El envoltorio existe para ser el CONTENEDOR de las container queries.
     La piel Cerrada tiene su card, que hace de contenedor; ésta no vive
     dentro de nada, y una container query no puede preguntarle el ancho a
     un elemento que no lo es —ni estilar al suyo propio—. --}}
<div class="zygma-table-tarjeta">
<div class="zygma-table-barra mb-3 flex flex-wrap items-center justify-between gap-2">

    {{-- `flex-1 min-w-0`: sin esto el grupo entero baja de línea en vez de
         envolver por dentro, y el botón de la derecha se descuelga con él. --}}
    <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
    {{-- Búsqueda. Con el selector de ámbito es un control partido —campo y
         botón compartiendo caja— como «seleccionar todo» y «masivas». --}}
    @php $conAmbito = $this->hasScopedSearch(); @endphp

    {{-- Sin columnas buscables no se pinta: un campo que se traga lo que
         escribes sin hacer nada no dice «aquí no se busca», dice «esto está
         roto». --}}
    @if ($this->hasSearch())
    {{-- El campo cede ancho al selector. Va justo: la barra ya envolvía al
         añadir el control, y vuelve a hacerlo al acotar —el número del botón
         cuesta 15px—. Con esto caben las dos situaciones en una línea. --}}
    <div class="zygma-table-buscador flex items-center">
        <div @class(['relative', 'w-56' => ! $conAmbito, 'w-40' => $conAmbito])>
            @svg('lucide-search', 'pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-content-subtle')
            <input
                wire:model.live.debounce.400ms="search"
                type="search"
                placeholder="{{ __('zygma-tables::table.search') }}"
                @class([
                    'h-8 w-full border border-line bg-panel pl-9 pr-3 text-sm text-content placeholder-content-subtle focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500',
                    'rounded-lg' => ! $conAmbito,
                    // Sin borde derecho: el filete que parte el control es el
                    // borde izquierdo del selector, y dos bordes contiguos
                    // pintan 2px.
                    'rounded-l-lg border-r-0' => $conAmbito,
                ])
            />
        </div>

        @if ($conAmbito)
            <x-ui.table.search-scope :options="$this->searchScopeOptions()" :selected="$this->searchIn" />
        @endif
    </div>
    @endif

    @if ($filters)
        <button
            type="button"
            @click="showFilters = !showFilters"
            :class="showFilters || @js($active > 0)
                ? 'border-primary-500 bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400'
                : 'border-line bg-panel text-content-muted hover:bg-panel-alt hover:text-content dark:bg-panel'"
            class="zygma-table-accion relative inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-sm transition-colors"
        >
            <x-ui.table.hint :text="__('zygma-tables::table.filters_hint')" />
            @svg('lucide-sliders-horizontal', 'size-3.5 stroke-[1.5]')
            <span class="zygma-table-rotulo-boton">{{ __('zygma-tables::table.filters') }}</span>
            @if ($active)
                <span class="flex size-2 rounded-full bg-primary-500"></span>
            @endif
        </button>
    @endif

    {{-- El selector de universo va aquí, junto a los filtros pero separado de
         ellos: comparte barra porque acota lo que se ve, no panel porque no es
         un filtro más. --}}
    {{ $columns ?? '' }}

    {{ $status ?? '' }}

    {{-- El orden aplicado vive aquí y no sobre la tabla: la barra ya existe
         siempre, así que mostrarlo no desplaza nada. --}}
    {{ $sort ?? '' }}

    </div>

    {{-- Selección y acciones masivas van a la derecha, pegadas al botón de
         crear: los controles de la izquierda acotan lo que se ve, y estos
         actúan sobre lo que ya está en pantalla. --}}
    <div class="flex shrink-0 items-center gap-2">
        {{ $bulk ?? '' }}

        {{ $slot }}
    </div>
</div>
</div>

{{-- El aviso del ámbito, bajo la barra. Aquí puede crecer sin apretar los
     controles, y se lee como una nota de la tabla y no del campo. --}}
@if ($this->hasScopedSearch())
    <x-ui.table.search-notice :options="$this->searchScopeOptions()" :selected="$this->searchIn" />
@endif
