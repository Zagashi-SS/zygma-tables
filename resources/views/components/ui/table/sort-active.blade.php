{{--
    Por qué columnas está ordenada la tabla, cuando no es el orden de fábrica.

    Ordenar cambia lo que ves sin dejar más rastro que una flecha en la
    cabecera, que se pierde al hacer scroll o si la columna cae fuera del ancho
    visible. Esto lo dice con palabras y deja deshacerlo.

    Y desde LDT-11 hace una segunda cosa: **es la vía para operar la cadena sin
    ratón ni `shift`**. Añadir un criterio en la cabecera es `shift+clic`, que en
    un móvil no existe y con lector de pantalla no se descubre. Aquí la cadena
    ya se está leyendo, así que quitar de ella no añade ningún control nuevo a
    una cabecera que ya tiene botón de orden, chinche, mango y arrastre.

    Vive en la barra y no sobre la tabla porque la barra ya existe siempre: un
    aviso que aparece en el flujo empujaba la tabla 62px hacia abajo justo
    cuando el usuario acababa de fijar la vista en una fila.
--}}
@props([
    'headers',
    'show' => false,
])

@php
    // La cadena sale de `headers()`, que la reparte desde `activeSort()` — la
    // misma que aplica la consulta. Leerla de `$sort` en crudo enseñaría
    // criterios que el motor descarta por no ser `sortable()`.
    $cadena = collect($headers)
        ->filter(fn (array $h): bool => ($h['sortDirection'] ?? null) !== null)
        ->sortBy(fn (array $h): int => $h['sortPriority'] ?? 1)
        ->values();
@endphp

@if ($show && $cadena->isNotEmpty())
    <div class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-line bg-panel py-1.5 pl-2.5 pr-1.5 text-sm text-content-muted">
        <span class="sr-only">{{ __('zygma-tables::table.sorted_by') }} </span>

        @foreach ($cadena as $criterio)
            @php
                $frase = $criterio['label'].', '
                    .($criterio['sortDirection'] === 'asc' ? __('zygma-tables::table.sort_asc') : __('zygma-tables::table.sort_desc'));
            @endphp

            @if (! $loop->first)
                {{-- «luego» y no una coma: la coma se lee como una lista de
                     iguales, y aquí el segundo sólo desempata al primero. --}}
                <span class="shrink-0 text-xs text-content-subtle">{{ __('zygma-tables::table.sort_then') }}</span>
            @endif

            <span title="{{ $frase }}" class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap">
                @svg($criterio['sortDirection'] === 'asc' ? 'lucide-arrow-up-narrow-wide' : 'lucide-arrow-down-wide-narrow', 'size-4 shrink-0 text-content-subtle', ['aria-hidden' => 'true'])
                <span class="font-medium text-content">{{ $criterio['label'] }}</span>

                <button
                    type="button"
                    wire:click="removeSort('{{ $criterio['index'] }}')"
                    aria-label="{{ __('zygma-tables::table.sort_remove', ['column' => $criterio['label']]) }}"
                    title="{{ __('zygma-tables::table.sort_remove', ['column' => $criterio['label']]) }}"
                    class="flex cursor-pointer items-center rounded p-0.5 text-content-subtle transition-colors duration-150 hover:bg-panel-alt hover:text-content focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500"
                >
                    @svg('lucide-x', 'size-3.5')
                </button>
            </span>
        @endforeach

        {{-- Volver al orden de fábrica sólo aparece con cadena: con un criterio
             su equis ya hace lo mismo, y dos botones que hacen lo mismo obligan
             a compararlos antes de pulsar cualquiera. --}}
        @if ($cadena->count() > 1)
            <button
                type="button"
                wire:click="resetSort"
                aria-label="{{ __('zygma-tables::table.sort_reset') }}"
                title="{{ __('zygma-tables::table.sort_reset') }}"
                class="ml-1 flex cursor-pointer items-center rounded border-l border-line pl-1.5 text-content-subtle transition-colors duration-150 hover:text-content focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500"
            >
                @svg('lucide-list-restart', 'size-3.5')
            </button>
        @endif
    </div>
@endif
