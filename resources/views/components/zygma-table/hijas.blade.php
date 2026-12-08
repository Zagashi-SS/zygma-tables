{{--
    Las filas hijas de una fila desplegada (LDT-55).

    **Comparten la rejilla del padre**: cada hija es un `<tr>` más del cuerpo,
    y cada dato cae bajo la columna del padre que eligió `childColumns()` por
    su clave. Así se leen como una extensión de la fila y no como otra tabla, y
    heredan gratis el ancho y el fijado de cada columna.

    **Pero llevan cabeceras propias**, en una fila que abre el bloque: lo que
    se guarda de un referido no tiene por qué ser lo que se guarda de un
    cliente —su tipo de sangre, su dirección, cuántas compras lleva—, así que
    la columna del padre presta el ANCHO y no el significado. Por lo mismo la
    alineación es la de la hija: un total bajo una columna de texto va a la
    derecha.

    Se probó antes una sub-tabla anidada en una fila de `colspan` completo; se
    descartó porque obligaba a leer dos rejillas que no coincidían, con el
    nombre del referido a una distancia distinta que el del cliente.

    Hereda del que la incluye `$visibles`, `$selectable`, `$selected`,
    `$selectingAll`, `$origen`, las funciones de fijado y los bloques `@cell`;
    lo propio llega explícito:

    - `$row`           el padre.
    - `$hijas`         su colección, ya cargada. Vacía significa «no tiene».
    - `$childHeaders`  las columnas de la hija, por índice de la del padre.
--}}
@php
    // Todo el ancho de la tabla: las declaradas más las que pinta la vista.
    $ancho = count($visibles) + $prefijas;
@endphp

{{-- El bloque se ENCIERRA entre dos franjas `line-strong`: así se lee como
     una sección aparte de la fila padre, que hace de título. Del color del
     filete y no del lienzo: en oscuro el lienzo (#0a0a0b) y el panel (#121213)
     no se distinguen, y la franja desaparecía.

     Dentro, la forma de la tabla —cabecera y filas intercaladas— con un tono
     propio (`_hijas.css`): con los grises del padre, la cabecera de las hijas
     se leía como otra cabecera de la tabla y sus filas como más resultados.

     Se probó antes rellenar el bloque entero con `row-alt` y una guía vertical
     en la columna del chevrón: la separación con el padre no se veía. --}}
<tr data-hija-margen data-hija-de="{{ $row->getKey() }}" aria-hidden="true" wire:key="hijas-arriba-{{ $row->getKey() }}">
    <td colspan="{{ $ancho }}" class="h-0.5 p-0"></td>
</tr>

@if ($hijas->isNotEmpty())
    {{-- Va en el cuerpo y no en el `<thead>` porque es de este bloque y no de
         la tabla. La caja es la del `<th>` del padre (LDT-39); el color, el
         del bloque, en `_hijas.css`. --}}
    <tr data-hija-cabecera data-hija-de="{{ $row->getKey() }}" class="border-b border-line-strong" wire:key="hijas-cabecera-{{ $row->getKey() }}">
        @if ($selectable)
            <td style="{{ $fijadaSeleccion(3) }}" data-seleccion class="w-8 px-2 text-center"></td>
        @endif
        <td style="{{ $fijadaDespliegue(3) }}" data-despliegue class="w-6 px-0"></td>
        @foreach ($visibles as $header)
            @php $hijo = $childHeaders[$header['index']] ?? null; @endphp
            <th scope="col" style="{{ $fijada($header, 2) }}"
                @class([
                    'text-'.($hijo['align'] ?? 'left'),
                    'whitespace-nowrap py-1.5 text-[0.6875rem] font-semibold uppercase tracking-wider',
                    'px-2' => $header['index'] === 'action',
                    'px-4' => $header['index'] !== 'action',
                ])>
                {{ $hijo['label'] ?? '' }}
            </th>
        @endforeach
    </tr>
@endif

@forelse ($hijas as $hija)
    {{-- Intercaladas siempre, tenga o no franjas el padre: son pocas filas
         entre dos marcos, y la franja es lo que deja seguir una fila de punta
         a punta. El color lo pone `_hijas.css`, con su propio tono. --}}
    @php $hijaMarcada = $selectable && $childSelected ? $childSelected($row, $hija) : false; @endphp
    <tr data-hija data-hija-de="{{ $row->getKey() }}" @if ($loop->even) data-par @endif @if ($hijaMarcada) data-marcada @endif class="border-t border-line" wire:key="hija-{{ $row->getKey() }}-{{ $hija->getKey() }}">
        @if ($selectable)
            <td style="{{ $fijadaSeleccion(3) }}" data-seleccion class="w-8 px-2 text-center py-3">
                {{-- La casilla de la hija. Marcar al padre las arrastra a
                     todas; desmarcar una la suelta y deja al padre en
                     indeterminado.

                     Con el padre sin marcar se bloquea: el estado son padres
                     marcados menos hijas soltadas, y una hija marcada sola no
                     cabe en él. Pulsarla apuntaba una exclusión que nadie veía,
                     y al marcar después al padre esa hija ya salía suelta.

                     El estado entra en el `wire:key` por lo mismo que en la
                     del padre: que el morph reponga la casilla y no se quede
                     con el `checked` que el clic le dejó en el navegador. --}}
                @if ($childSelected)
                    @php
                        $padreMarcado = $selectingAll || in_array((string) $row->getKey(), $selected, true);
                    @endphp
                    <input
                        type="checkbox"
                        wire:key="child-check-{{ $hija->getKey() }}-{{ $hijaMarcada ? 'on' : 'off' }}"
                        wire:click="toggleChildSelection('{{ $hija->getKey() }}')"
                        @checked($hijaMarcada)
                        @disabled(! $padreMarcado)
                        aria-label="{{ __('zygma-tables::table.select_row') }}"
                        @class([$casilla, 'cursor-pointer' => $padreMarcado, 'cursor-not-allowed opacity-50' => ! $padreMarcado])
                    />
                @endif
            </td>
        @endif

        <td style="{{ $fijadaDespliegue(3) }}" data-despliegue class="w-6 px-0"></td>

        @foreach ($visibles as $header)
            @php
                $hijo = $childHeaders[$header['index']] ?? null;

                // El mismo mecanismo que las celdas del padre: el índice nombra
                // al bloque, con los puntos vueltos guiones bajos. Por eso las
                // hijas se declaran bajo `child.` — así nunca chocan con una
                // columna del padre que se llame igual.
                $cell = $hijo ? 'cell_'.str_replace('.', '_', $hijo['index']) : null;

                // El prefijo nombra al BLOQUE, no al dato: la hija guarda su
                // `username` en `username`, no en `child.username`. Sin quitarlo,
                // `data_get()` buscaría una propiedad `child` que no existe y la
                // fila saldría vacía sin un solo error.
                $ruta = $hijo && str_starts_with($hijo['index'], 'child.')
                    ? substr($hijo['index'], 6)
                    : $hijo['index'] ?? null;
            @endphp
            {{-- El relleno es el de la columna del padre, que es lo que alinea
                 las dos filas; la alineación, la de la hija, que es la que sabe
                 qué dato lleva. --}}
            {{-- La acción de la hija lleva `data-acciones` como la del padre:
                 en fichas baja al pie de su tarjeta (LDT-124). Sólo si hay
                 hija declarada: sin ella sería un pie vacío con su filete. --}}
            <td @if ($hijo) data-label="{{ $hijo['label'] }}" @endif
                @if ($hijo && $header['index'] === 'action') data-acciones @endif
                style="{{ $fijada($header, 2) }}"
                @class([
                    'text-'.($hijo['align'] ?? 'left'), 'py-3 text-content',
                    'px-2' => $header['index'] === 'action',
                    'px-4' => $header['index'] !== 'action',
                ])>
                @if ($hijo)
                    @if ($hijo['cell'] ?? false)
                        {{ $$cell($hija) }}
                    @else
                        {{ data_get($hija, $ruta) }}
                    @endif
                @endif
            </td>
        @endforeach
    </tr>
@empty
    {{-- Regla 9: desplegar y no ver nada deja al usuario sin saber si falló o
         si de verdad no hay. El aviso arranca donde arrancan los datos, no
         bajo la casilla. --}}
    <tr data-hija data-hija-de="{{ $row->getKey() }}" wire:key="hijas-{{ $row->getKey() }}">
        @if ($selectable)
            <td style="{{ $fijadaSeleccion(3) }}" data-seleccion class="w-8 px-2 text-center py-3"></td>
        @endif
        <td style="{{ $fijadaDespliegue(3) }}" data-despliegue class="w-6 px-0"></td>
        {{-- El texto va fijado por dentro, como el rótulo de un grupo: la
             celda abarca toda la fila, y sin el anclaje el aviso se iba con el
             scroll horizontal y dejaba una franja vacía bajo el padre. --}}
        <td colspan="{{ count($visibles) }}" class="px-4 py-3 text-content-muted">
            <span class="sticky block w-fit" style="left: {{ $origen ? 'calc('.$origen.' + 0.5rem)' : '1rem' }}">
                {{ __('zygma-tables::table.no_children') }}
            </span>
        </td>
    </tr>
@endforelse

<tr data-hija-margen data-hija-de="{{ $row->getKey() }}" aria-hidden="true" wire:key="hijas-abajo-{{ $row->getKey() }}">
    <td colspan="{{ $ancho }}" class="h-0.5 p-0"></td>
</tr>
