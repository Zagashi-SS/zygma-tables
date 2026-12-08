{{--
    El rail de facetas: los valores de UN filtro, con cuántas filas hay detrás
    de cada uno antes de elegirlo.

    Es la diferencia entre «filtrar por marca» y «ver que de Nu hay 14 y de BBVA
    3». El panel de filtros acota fino y con formulario; esto se lee de un
    vistazo y se pulsa una vez. Por eso conviven: hacen trabajos distintos.

    **La cuenta no la hace esta vista.** Sale de `facetCounts()`, que cuenta
    sobre la consulta con todos los filtros puestos MENOS el de la propia
    faceta. Si el rail contara por su cuenta habría dos formas de contar lo
    mismo en la misma pantalla, y se separarían.

    ── Por qué el valor activo no lleva filete de color ──

    Un `border-left` de color es el atajo de siempre para «éste está elegido», y
    aquí compite con la propia lista: siete filetes verticales al lado de siete
    rótulos son catorce cosas que leer. El estado va en el fondo y el peso, que
    es lo que ya usa el selector de universo dos pulgadas más arriba — la misma
    pantalla no debería decir «elegido» de dos maneras.

    ── El valor sin dato ──

    Llega con la clave vacía, que es como PHP traduce el `NULL` de la base. Se
    pinta y no se esconde: sin él, la suma del rail no cuadra con el total y
    nadie sabe dónde está la diferencia.
--}}
@props([
    // El `Filter` marcado con `->faceta()`. Sin él no se pinta nada.
    'filter' => null,
    // Valor => total, tal cual lo devuelve `facetCounts()`.
    'counts' => [],
    // Lo elegido ahora, que es el valor de la propiedad pública del filtro.
    'current' => '',
    // El total del conjunto, para la entrada de arriba.
    'total' => 0,
    // Si puede plegarse. La piel Estándar lo pide porque el rail vive dentro de
    // la card y ahí el ancho es prestado; a sangre no hace falta.
    'collapsible' => false,
    // Rótulo del «sin acotar» de arriba. Lo pone el consumidor porque es el
    // nombre de lo que lista: «Todos los productos», no «Todos».
    'all' => null,
    // Cómo se titula el rail. Por defecto el rótulo de la faceta, porque eso es
    // lo que lista. Cuando además ACOGE los demás filtros —por la ranura— deja
    // de ser «Categoría» y pasa a ser «Filtros»: el título tiene que nombrar
    // todo lo que hay dentro, no sólo la primera mitad.
    'title' => null,
    'icon' => null,
    // Cuántos filtros hay puestos. Pinta el punto del encabezado, que es lo
    // único que dice «aquí dentro hay algo» cuando está plegado.
    'active' => 0,
])

@php
    $opciones = $filter?->options() ?? [];
@endphp

{{-- Una faceta de un solo valor no ayuda a elegir: no hay nada entre lo que
     elegir. Se calla en vez de ocupar una columna diciendo lo obvio. --}}
@if ($filter && count($opciones) > 1)
    {{-- `$attributes` sobre la raíz: sin esto, un `class` o un `style` que le
         pase quien lo coloca se pierde sin decir nada. Costó encontrarlo — se
         le estaba dando un `max-height` desde la vista y el rail seguía
         creciendo, y el CSS parecía el culpable. --}}
    <nav
        {{ $attributes->merge(['class' => 'zygma-table-facetas']) }}
        aria-label="{{ $filter->label }}"
        @if ($collapsible)
            x-data="{
                abierto: $persist(true).as('zygma-table-facetas-{{ $filter->index }}'),
            }"
            :data-plegado="! abierto"
        @endif
    >
        {{-- El encabezado. Plegado es lo ÚNICO que queda, así que tiene que
             poder pulsarse entero y decir qué hay dentro sin abrirlo: de ahí
             que el icono y el punto vivan aquí y no en la lista. --}}
        @if ($collapsible)
            <button
                type="button"
                x-on:click="abierto = ! abierto"
                :aria-expanded="abierto.toString()"
                :aria-label="abierto
                    ? @js(__('zygma-tables::table.facets.collapse'))
                    : @js(__('zygma-tables::table.facets.expand'))"
                class="zygma-table-facetas-titulo"
            >
                @if ($icon)
                    @svg($icon, 'size-4 shrink-0')
                @endif

                <span class="zygma-table-facetas-rotulo truncate">{{ $title ?? $filter->label }}</span>

                {{-- El punto dice «hay algo puesto» con el rail cerrado, que es
                     cuando no se puede ver qué. Va antes del chevrón para que no
                     se lea como parte del interruptor. --}}
                @if ($active)
                    <span class="zygma-table-facetas-punto" aria-hidden="true"></span>
                    <span class="sr-only">{{ trans_choice('zygma-tables::table.facets.on', $active, ['count' => $active]) }}</span>
                @endif

                @svg('lucide-chevron-left', 'zygma-table-facetas-chevron size-3.5 shrink-0 transition-transform',
                    ['x-bind:class' => "! abierto && 'rotate-180'"])
            </button>
        @else
            <div class="zygma-table-facetas-titulo">
                @if ($icon)
                    @svg($icon, 'size-4 shrink-0')
                @endif
                <span class="zygma-table-facetas-rotulo truncate">{{ $title ?? $filter->label }}</span>
            </div>
        @endif

        {{-- El contenido se DISUELVE mientras el rail se estrecha; no se
             encoge con él. Lleva ancho fijo para que el texto no se reordene
             durante la animación: sin eso, los rótulos van saltando de línea
             a medida que la columna se cierra y el plegado parece un
             accidente. --}}
        <div class="zygma-table-facetas-cuerpo zygma-table-scroll">
        <ul class="zygma-table-facetas-lista">
            {{-- Quitar la faceta. Va arriba y con el total porque es el estado
                 de partida, no una opción más de la lista. --}}
            <li>
                <button
                    type="button"
                    wire:click="clearFilter('{{ $filter->property() }}')"
                    @aria-current="$current === '' ? 'true' : false"
                    @class(['zygma-table-faceta', 'zygma-table-faceta-puesta' => $current === ''])
                >
                    <span class="truncate">{{ $all ?? __('zygma-tables::table.facets.all') }}</span>
                    <span class="zygma-table-faceta-cuenta">{{ \Illuminate\Support\Number::format($total, locale: app()->getLocale()) }}</span>
                </button>
            </li>

            @foreach ($opciones as $valor => $rotulo)
                @php
                    $cuantas = $counts[$valor] ?? 0;
                    $activa = (string) $current === (string) $valor;
                @endphp
                <li>
                    {{-- Un valor sin filas se queda, apagado y pulsable. Se
                         queda porque su ausencia no se distingue de «nunca
                         existió», y sigue pulsable porque el estado vacío de la
                         tabla ya explica qué pasó y cómo volver. --}}
                    <button
                        type="button"
                        wire:click="$set('{{ $filter->property() }}', @js($valor))"
                        @aria-current="$activa ? 'true' : false"
                        @class([
                            'zygma-table-faceta',
                            'zygma-table-faceta-puesta' => $activa,
                            'zygma-table-faceta-vacia' => $cuantas === 0 && ! $activa,
                        ])
                    >
                        <span class="truncate">{{ $rotulo }}</span>
                        <span class="zygma-table-faceta-cuenta">{{ \Illuminate\Support\Number::format($cuantas, locale: app()->getLocale()) }}</span>
                    </button>
                </li>
            @endforeach
        </ul>

        {{-- Los demás filtros, si el consumidor los trae aquí en vez de dejarlos
             en el panel. Van DEBAJO de la faceta y no encima: la lista con
             conteos es lo que se mira primero, y un par de desplegables delante
             la empuja fuera de la vista. --}}
        @if (trim($slot) !== '')
            <div class="zygma-table-facetas-mas">
                {{ $slot }}
            </div>
        @endif
        </div>
    </nav>
@endif
