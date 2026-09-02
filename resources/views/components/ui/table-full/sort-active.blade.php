{{--
    Variante «full» de la chapa de orden: mismo contenido que
    `x-ui.table.sort-active`, con el patrón del selector de universo — nombre
    delante, valor detrás, sin caja.

    En la vista de página es un chip con borde, que allí flota sobre el fondo y
    necesita contorno para existir. Aquí vive en una celda de la barra, y un
    contorno dentro de otro contorno lo convertía en un botón que pedía ser
    pulsado sin serlo.

    El porqué de la cadena y de por qué se opera desde aquí está en la otra.
--}}
@props([
    'headers',
    'show' => false,
])

@php
    // Igual que en la variante de página: la cadena sale de `headers()`, que la
    // reparte desde la misma `activeSort()` que aplica la consulta.
    $cadena = collect($headers)
        ->filter(fn (array $h): bool => ($h['sortDirection'] ?? null) !== null)
        ->sortBy(fn (array $h): int => $h['sortPriority'] ?? 1)
        ->values();
@endphp

@if ($show && $cadena->isNotEmpty())
    <div class="flex items-center gap-1.5">
        <span class="shrink-0 text-xs text-content-subtle">{{ __('zygma-tables::table.sorted_by') }}</span>

        @foreach ($cadena as $criterio)
            @php
                $frase = $criterio['label'].', '
                    .($criterio['sortDirection'] === 'asc' ? __('zygma-tables::table.sort_asc') : __('zygma-tables::table.sort_desc'));
            @endphp

            @if (! $loop->first)
                <span class="shrink-0 text-xs text-content-subtle">{{ __('zygma-tables::table.sort_then') }}</span>
            @endif

            <span title="{{ $frase }}" class="flex shrink-0 items-center gap-1 whitespace-nowrap text-sm">
                @svg($criterio['sortDirection'] === 'asc' ? 'lucide-arrow-up-narrow-wide' : 'lucide-arrow-down-wide-narrow', 'size-3.5 shrink-0 text-content-subtle', ['aria-hidden' => 'true'])
                <span class="font-medium text-content">{{ $criterio['label'] }}</span>

                <button
                    type="button"
                    wire:click="removeSort('{{ $criterio['index'] }}')"
                    aria-label="{{ __('zygma-tables::table.sort_remove', ['column' => $criterio['label']]) }}"
                    title="{{ __('zygma-tables::table.sort_remove', ['column' => $criterio['label']]) }}"
                    class="flex cursor-pointer items-center rounded p-0.5 text-content-subtle transition-colors hover:bg-panel-alt hover:text-content focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500"
                >
                    @svg('lucide-x', 'size-3.5')
                </button>
            </span>
        @endforeach

        @if ($cadena->count() > 1)
            <button
                type="button"
                wire:click="resetSort"
                aria-label="{{ __('zygma-tables::table.sort_reset') }}"
                title="{{ __('zygma-tables::table.sort_reset') }}"
                class="flex cursor-pointer items-center rounded p-1 text-content-subtle transition-colors hover:bg-panel-alt hover:text-content focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500"
            >
                @svg('lucide-list-restart', 'size-3.5')
            </button>
        @endif
    </div>
@endif
