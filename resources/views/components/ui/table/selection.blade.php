{{--
    El control de selección de la barra: cuántas filas hay elegidas y qué se
    puede hacer con ellas.

    Es una sola pieza y no dos etiquetas sueltas porque las dos mitades comparten
    caja: `select-all` redondea por la izquierda, `bulk` por la derecha, y el
    filete entre ellas es el borde izquierdo de la segunda. Repartir eso entre
    dos componentes obliga a mantener sincronizados dos archivos para que el
    grupo no se descuadre; aquí la vista escribe una etiqueta y el reparto es
    asunto de este archivo.

    El conteo es la pieza del MEDIO, entre la casilla y el menú. Antes iba fuera
    y delante (LDT-19), porque como insignia dentro del botón de masivas
    aparecía y desaparecía ensanchándolo, y el usuario marcaba una fila y el
    botón que iba a pulsar se movía. Como celda propia no empuja a nadie: su
    ancho es fijo y lo que cambia es lo que hay dentro.

    Y siempre hay algo dentro. Sin selección enseña un icono de «ninguna
    elegida»; con una o más, la cifra en el acento de marca, como el número de
    página del paginador. Un hueco vacío en medio de un control partido se lee
    como una pieza rota, no como «cero».

    Los slots son los del menú: `export` arriba, el resto abajo. Sólo pasan de
    largo hasta `<x-ui.table.bulk>`.
--}}
@props([
    'count' => 0,
    'total' => 0,
    'selectingAll' => false,
    'dense' => false,
    // Como en el selector de columnas: en la piel a sangre los controles son
    // celdas de la franja, sin caja propia, y el conteo es una celda más.
    'bare' => false,
    // Si el hueco del conteo se reserva cuando no hay selección. En una barra
    // donde el control tiene vecinos a la derecha sí —así no se desplazan al
    // marcar la primera fila—, pero en un grupo alineado a la derecha crecer
    // sólo empuja hacia la izquierda, y el hueco vacío se lee como un botón
    // que falta entre «Columnas» y «Masivas». Medido: 40px de nada.
    'reserveCount' => true,
])

@php
    $etiqueta = trans_choice('zygma-tables::table.selected', $count, ['count' => number_format($count)]);

    // Sin acciones no hay menú: «Masivas» abría una lista vacía. El conteo
    // cierra entonces el grupo y se lleva el redondeo de la derecha.
    $hayAcciones = $slot->isNotEmpty() || (isset($export) && $export->isNotEmpty());
@endphp

{{-- Sólo la cifra, no «12 filas seleccionadas»: el texto entero mide 128px y en
     la barra estándar sólo sobran 55, así que al marcar la primera fila la barra
     envolvía y la tabla bajaba de golpe — el mismo empujón que la franja de
     antes (LDT-19).

     Fuera de la piel a sangre el hueco se reserva aunque no haya selección: son
     40px, caben de sobra, y así el control está en el mismo sitio antes y
     después de marcar. En la franja, donde el hueco elástico absorbe lo que
     crezca, la celda no existe hasta que hay algo que contar. --}}
{{-- En la piel a sangre el conteo sigue siendo una celda de la franja: allí
     los controles no tienen caja propia y el reparto lo hace el filete. --}}
@if ($bare && $count > 0)
    <p aria-live="polite" title="{{ $etiqueta }}"
       class="flex shrink-0 items-center justify-end border-r border-line px-2.5">
        <span class="sr-only">{{ $etiqueta }}</span>
        <span aria-hidden="true" class="text-xs font-medium tabular-nums text-primary-500">{{ number_format($count) }}</span>
    </p>
@endif

<div @class(['zygma-table-masivas flex shrink-0', 'items-stretch' => $bare, 'items-center' => ! $bare])>
    <x-ui.table.select-all
        :count="$count"
        :total="$total"
        :selecting-all="$selectingAll"
        :dense="$dense"
        :bare="$bare"
    />

    @unless ($bare)
        {{-- El segmento del medio. Comparte alto y filete con sus vecinos y no
             redondea por ningún lado: es el que los une. --}}
        <p
            aria-live="polite"
            title="{{ $etiqueta }}"
            @class([
                'flex shrink-0 items-center justify-center border-y border-l border-line bg-panel',
                'rounded-r-lg border-r' => ! $hayAcciones,
                'size-8' => ! $dense,
                'h-7 w-8' => $dense,
            ])
        >
            <span class="sr-only">{{ $etiqueta }}</span>

            @if ($count > 0)
                {{-- `primary-500` y no la pareja 600/400 de siempre: ése es el naranja de
                     marca, el del tinte de la página actual en el paginador. La
                     variante oscura de esa pareja es un tostado, y la cifra dejaba de
                     leerse como «hay algo elegido». --}}
                <span aria-hidden="true" class="text-xs font-semibold tabular-nums text-primary-500">{{ number_format($count) }}</span>
            @else
                @svg('lucide-square-dashed', 'size-3.5 stroke-[1.5] text-content-subtle', ['aria-hidden' => 'true'])
            @endif
        </p>
    @endunless

    @if ($hayAcciones)
        <x-ui.table.bulk :count="$count" :dense="$dense" :bare="$bare">
            <x-slot:export>{{ $export ?? '' }}</x-slot:export>

            {{ $slot }}
        </x-ui.table.bulk>
    @endif
</div>
