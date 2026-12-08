{{--
    Estado vacío de una tabla. Son dos situaciones distintas y la respuesta
    correcta no es la misma:

    · **Nada que mostrar todavía** — el módulo está recién creado. Es el mejor
      momento para explicar el dominio (regla 5 de la casa) y ofrecer el primer
      registro. El usuario no ha hecho nada mal.
    · **La consulta no devuelve nada** — hay búsqueda o filtros puestos. Aquí
      explicar el dominio sobra: el usuario ya sabe qué es un producto, lo que
      necesita es saber qué está acotando y poder deshacerlo.
    · **La papelera está vacía** — se está mirando el universo «eliminados» y no
      hay nada borrado. Decir «aún no hay productos» ahí es falso: hay
      trescientos, sólo que ninguno en la papelera.

    Mezclarlas —un «no hay productos» cuando lo que pasa es que buscaste «zzz»—
    hace pensar que la tabla está vacía cuando está filtrada.

    La imagen es geometría, no ilustración: son las filas que aparecerán aquí,
    dibujadas en hueco. Enseña qué va a ocupar este sitio sin fingir un dibujo.
--}}
@props([
    'icon' => 'lucide-table-2',
    'search' => '',
    'filters' => 0,
    'title' => null,
    'action' => null,
    'status' => 'activos',
])

@php
    $trashed = $status === 'eliminados';
    $narrowed = $search !== '' || $filters > 0;
@endphp

<div class="zygma-table-vacio mx-auto flex max-w-sm flex-col items-center gap-4 py-6 text-center">

    {{-- Las filas que irían aquí, en hueco, con el icono encima. --}}
    <div class="relative">
        <svg viewBox="0 0 132 76" class="h-16 w-32 text-line" fill="none" aria-hidden="true">
            <rect x="0.5" y="0.5" width="131" height="17" rx="3.5" fill="currentColor" fill-opacity="0.55" />
            <rect x="0.5" y="24.5" width="131" height="14" rx="3.5" stroke="currentColor" />
            <rect x="0.5" y="44.5" width="131" height="14" rx="3.5" stroke="currentColor" stroke-opacity="0.7" />
            <rect x="0.5" y="64.5" width="131" height="11" rx="3.5" stroke="currentColor" stroke-opacity="0.4" />
        </svg>

        <span class="absolute -bottom-1 left-1/2 flex size-10 -translate-x-1/2 items-center justify-center rounded-full border border-line bg-panel text-content-subtle shadow-sm">
            @svg($narrowed ? 'lucide-search-x' : ($trashed ? 'lucide-trash-2' : $icon), 'size-5')
        </span>
    </div>

    <div class="mt-3 space-y-1.5">
        <p class="text-sm font-semibold text-content">
            @if ($narrowed)
                {{ __('zygma-tables::table.empty_narrowed_title') }}
            @elseif ($trashed)
                {{ __('zygma-tables::table.empty_trashed_title') }}
            @else
                {{ $title ?? __('zygma-tables::table.empty') }}
            @endif
        </p>

        <p class="text-sm leading-relaxed text-content-muted">
            @if ($narrowed)
                @if ($search !== '' && $filters > 0)
                    {{ __('zygma-tables::table.empty_narrowed_both', ['search' => $search, 'count' => $filters]) }}
                @elseif ($search !== '')
                    {{ __('zygma-tables::table.empty_narrowed_search', ['search' => $search]) }}
                @else
                    {{ trans_choice('zygma-tables::table.empty_narrowed_filters', $filters, ['count' => $filters]) }}
                @endif
            @elseif ($trashed)
                {{ __('zygma-tables::table.empty_trashed') }}
            @else
                {{ $slot }}
            @endif
        </p>
    </div>

    <div class="mt-1 flex flex-wrap items-center justify-center gap-2">
        @if ($narrowed)
            <button
                type="button"
                x-on:click="$wire.set('search', ''); $wire.clearFilters()"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-panel px-3 py-1.5 text-sm text-content-muted transition-colors hover:border-primary-400 hover:text-content focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
            >
                @svg('lucide-rotate-ccw', 'size-3.5')
                {{ __('zygma-tables::table.empty_reset') }}
            </button>
        @elseif ($trashed)
            <button
                type="button"
                wire:click="$set('status', 'activos')"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-panel px-3 py-1.5 text-sm text-content-muted transition-colors hover:border-primary-400 hover:text-content focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
            >
                @svg('lucide-corner-up-left', 'size-3.5')
                {{ __('zygma-tables::table.empty_trashed_back') }}
            </button>
        @else
            {{ $action }}
        @endif
    </div>
</div>
