{{--
    Pie de tabla. Dos preguntas distintas, separadas en el espacio:

    izquierda   cuántas filas veo, y dónde estoy dentro del total
    derecha     cómo me muevo

    Se oculta entero sin resultados: un «mostrar 25» sobre una tabla vacía no
    ofrece nada que decidir. El estado vacío lo pinta la tabla, que es donde el
    usuario está mirando.

    `entity` nombra lo que se cuenta —«3.631 productos»—. El genérico
    «resultados» sólo es exacto después de buscar; el nombre del dominio lo es
    siempre.
--}}
@props([
    'rows',
    'options' => [10, 25, 50, 100],
    'entity' => null,
])

@if ($rows->total() > 0)
    <div class="zygma-table-tarjeta">
    <div class="zygma-table-pie mt-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">

        {{-- Una sola frase: cuántas filas ves, de cuántas hay. El selector va
             dentro porque es el número del que habla la frase.

             No lleva el rango «21–30»: el selector muestra el tamaño de página,
             que sólo coincide con el final del rango en la primera. Dónde estás
             ya lo dice el paginador, a dos centímetros. --}}
        <label class="flex items-center gap-2 text-sm text-content-muted">
            <span class="shrink-0">{{ __('zygma-tables::table.showing') }}</span>

            {{-- `appearance-none` más un chevron propio: la flecha del select
                 nativo la pinta el sistema operativo, que no conoce el tema. --}}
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

        {{-- Vista propia: la de Laravel repetía el rango en una frase larga y
             traía sus propios grises, ajenos al tema. --}}
        {{ $rows->links('zygma-tables::pagination.zygma-table') }}

    </div>
    </div>
@endif
