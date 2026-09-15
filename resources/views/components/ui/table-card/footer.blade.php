{{--
    El pie de la card: cuántas filas ves de cuántas hay, y el paginador.

    Es la última franja, así que no pinta borde abajo — lo cierra la card. El
    fondo tenue lo separa de los datos sin otro filete.

    Se oculta entero sin resultados, como el pie de las otras pieles: un
    «mostrar 25» sobre una tabla vacía no ofrece nada que decidir.
--}}
@props([
    'rows',
    'options' => [10, 25, 50, 100],
    'entity' => null,
])

@if ($rows->total() > 0)
    <div class="zygma-table-pie flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-line bg-panel-alt/40 px-4 py-3">
        <label class="flex items-center gap-2 text-sm text-content-muted">
            <span class="shrink-0">{{ __('zygma-tables::table.showing') }}</span>

            <span class="relative inline-flex">
                <select
                    wire:model.live="quantity"
                    class="cursor-pointer appearance-none rounded-lg border border-line bg-panel py-1.5 pl-3 pr-8 text-sm text-content tabular-nums transition-colors duration-150 hover:border-primary-400 focus-visible:border-primary-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
                >
                    @foreach ($options as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
                <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center">
                    @svg('lucide-chevron-down', 'size-3.5 text-content-subtle')
                </span>
            </span>

            <span class="shrink-0 tabular-nums">
                {{ __('zygma-tables::table.of') }}
                <span class="font-medium text-content">{{ \Illuminate\Support\Number::format($rows->total(), locale: app()->getLocale()) }}</span>
                {{ $entity ?? __('zygma-tables::table.records') }}
            </span>
        </label>

        {{-- La vista propia y no la de Laravel: la suya trae su propio
             «Mostrando 1 a 25 de 296 resultados», que aquí sería la segunda vez
             que se dice lo mismo en la misma franja. --}}
        <div class="shrink-0">{{ $rows->links('zygma-tables::pagination.zygma-table') }}</div>
    </div>
@endif
