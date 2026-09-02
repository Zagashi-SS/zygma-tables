{{--
    El control de selección de la barra: cuántas filas hay elegidas y qué se
    puede hacer con ellas.

    Es una sola pieza y no dos etiquetas sueltas porque las dos mitades comparten
    caja: `select-all` redondea por la izquierda, `bulk` por la derecha, y el
    filete entre ellas es el borde izquierdo de la segunda. Repartir eso entre
    dos componentes obliga a mantener sincronizados dos archivos para que el
    grupo no se descuadre; aquí la vista escribe una etiqueta y el reparto es
    asunto de este archivo.

    El conteo va **fuera** del control y delante (LDT-19). Como insignia dentro
    del botón de masivas, aparecer y desaparecer lo ensanchaba y empujaba a la
    mitad de al lado: el usuario marcaba una fila y el botón que iba a pulsar se
    movía. Delante, lo que crece es el hueco a la izquierda y los dos botones se
    quedan quietos.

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

@php $etiqueta = trans_choice('zygma-tables::table.selected', $count, ['count' => number_format($count)]); @endphp

{{-- Sólo la cifra, no «12 filas seleccionadas»: el texto entero mide 128px y en
     la barra estándar sólo sobran 55, así que al marcar la primera fila la barra
     envolvía y la tabla bajaba de golpe — el mismo empujón que la franja de
     antes (LDT-19).

     Fuera de la piel a sangre el hueco se reserva aunque no haya selección: son
     40px, caben de sobra, y así el control está en el mismo sitio antes y
     después de marcar. En la franja, donde el hueco elástico absorbe lo que
     crezca, la celda no existe hasta que hay algo que contar. --}}
@if (($reserveCount && ! $bare) || $count > 0)
    <p
        aria-live="polite"
        @if ($count > 0) title="{{ $etiqueta }}" @endif
        @class([
            'flex shrink-0 items-center justify-end',
            // Más apretada que las demás celdas de la franja: es la más
            // estrecha que hay y la franja va justa de ancho.
            'border-r border-line px-2.5' => $bare,
            // Cuatro cifras. A partir de ahí el número vuelve a empujar, pero
            // para entonces la selección hace rato que no cambia de tamaño.
            'min-w-10' => ! $bare && $reserveCount,
        ])
    >
        <span class="sr-only">{{ $etiqueta }}</span>

        @if ($count > 0)
            <span aria-hidden="true" @class([
                'text-xs font-medium tabular-nums',
                'rounded-full bg-primary-500 px-1.5 py-0.5 text-white' => ! $bare,
                'text-primary-600 dark:text-primary-400' => $bare,
            ])>{{ number_format($count) }}</span>
        @endif
    </p>
@endif

<div @class(['flex shrink-0', 'items-stretch' => $bare, 'items-center' => ! $bare])>
    <x-ui.table.select-all
        :count="$count"
        :total="$total"
        :selecting-all="$selectingAll"
        :dense="$dense"
        :bare="$bare"
    />

    <x-ui.table.bulk :count="$count" :dense="$dense" :bare="$bare">
        <x-slot:export>{{ $export ?? '' }}</x-slot:export>

        {{ $slot }}
    </x-ui.table.bulk>
</div>
