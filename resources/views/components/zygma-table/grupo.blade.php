{{--
    El encabezado de un grupo · una fila más del cuerpo (LDT-44).

    Se parte en DOS celdas y no en un `colspan` entero, y esa es la diferencia
    entre que funcione y no:

    - **La de selección** ocupa el sitio de la casilla de las filas y va fijada
      igual, con su mismo plano. Con un `colspan` que la incluía, la columna de
      masivas —que es `sticky left: 0`— se quedaba encima del rótulo, que es lo
      que se veía como un solapamiento.
    - **La del rótulo** abarca el resto y lleva DENTRO un elemento fijado a la
      izquierda: sin él, al desplazar en horizontal el nombre del grupo se iba
      con las columnas y quedaba una banda vacía. Un grupo del que no se ve el
      nombre no encabeza nada.

    Es pegajosa bajo la cabecera con `--zygma-table-cabecera` —el alto real que
    el motor mide y re-mide, la misma variable que usa la fila fijada—: en un
    grupo largo, saber en cuál estás importa más que releer los rótulos de
    columna.

    El total sale de `groupCounts()`, que agrega sobre el conjunto filtrado.
    Contar `$rows` daría el tamaño de lo que cabe en la página, que es otro
    número y se lee como si fuera éste.
--}}
@php
    $claveDelGrupo = data_get($row, $group->groupKey());
    $rotuloDelGrupo = data_get($row, $group->groupLabel());
    $totalDelGrupo = $groupCounts[$claveDelGrupo] ?? null;

    // Las filas de este grupo que están en ESTA página: es lo que la casilla
    // puede marcar. Un grupo partido entre dos páginas tiene aquí una parte.
    $enLaPagina = [];

    foreach ($rows as $candidata) {
        if ((string) data_get($candidata, $group->groupKey()) === (string) $claveDelGrupo) {
            $enLaPagina[] = (string) $candidata->getKey();
        }
    }

    $seleccionadas = count(array_intersect($selected, $enLaPagina));
    $todasMarcadas = $enLaPagina !== [] && $seleccionadas === count($enLaPagina);

    // El grupo continúa en otra página. Entonces la casilla NUNCA se pinta
    // llena aunque aquí esté todo marcado: prometería nueve filas y estaría
    // seleccionando cinco. El guion dice «hay parte» sin decir cuánta, que es
    // exactamente lo que se sabe.
    $grupoPartido = $totalDelGrupo !== null && count($enLaPagina) < $totalDelGrupo;
@endphp

<tr data-grupo class="bg-panel-alt">
    @if ($selectable)
        <td style="{{ $fijadaSeleccion(3) }}" data-seleccion class="w-8 border-y border-line bg-panel-alt px-2 py-2 text-center">
            {{-- Marca las filas del grupo que están en esta página, que es lo
                 mismo que hace la casilla de la cabecera con las de la página
                 entera. El guion aparece cuando sólo una parte está marcada, y
                 también cuando el grupo continúa en otra página: ahí la casilla
                 no puede prometer el grupo completo. --}}
            <input
                type="checkbox"
            {{-- El `wire:key` lleva el estado, como el de las filas y por la misma
                 razón: `indeterminate` es una propiedad del elemento y no un
                 atributo, así que si Livewire reutiliza la casilla el guion —o
                 la marca— se queda del render anterior. Con el estado en la
                 clave, la repone. --}}
                wire:key="grupo-check-{{ $claveDelGrupo }}-{{ $selectingAll ? 'all' : ($grupoPartido && $seleccionadas > 0 ? 'parte' : ($todasMarcadas ? 'llena' : ($seleccionadas > 0 ? 'guion' : 'vacia'))) }}"
                @checked($selectingAll || ($todasMarcadas && ! $grupoPartido))
                @disabled($selectingAll)
                x-init="$el.indeterminate = @js(! $selectingAll && $seleccionadas > 0 && (! $todasMarcadas || $grupoPartido))"
                @unless ($selectingAll)
                    wire:click="togglePageSelection({{ \Illuminate\Support\Js::from($enLaPagina) }})"
                @endunless
                aria-label="{{ __('zygma-tables::table.group.select', ['group' => $rotuloDelGrupo]) }}"
                class="{{ $casilla }} cursor-pointer"
            >
        </td>
    @endif

    @if ($expandible ?? false)
        <td style="{{ $fijadaDespliegue(3) }}" data-despliegue class="w-6 border-y border-line bg-panel-alt px-0 py-2"></td>
    @endif

    <td
        colspan="{{ count($visibles) }}"
        class="sticky border-y border-line bg-panel-alt px-4 py-2"
        {{-- El plano va inline como los de las celdas fijadas: por encima de
             una fila normal, y por debajo de la cabecera. --}}
        style="top: var(--zygma-table-cabecera, 0); z-index: 3"
    >
        {{-- Sin versalitas: el rótulo es un nombre propio —una categoría, un
             banco, una persona— y en mayúsculas se lee peor que el dato que
             encabeza. El peso y el filete ya lo separan de las filas. --}}
        {{-- El anclaje arranca DESPUÉS de las columnas que pinta la vista
             —casillas y chevrón, `$origen`— más el relleno de la celda. Con
             `left: 1rem` a secas, el rótulo se plantaba encima de la casilla
             del grupo en cuanto se desplazaba. --}}
        <span class="sticky flex w-fit items-center gap-2"
              style="left: {{ $origen ? 'calc('.$origen.' + 0.5rem)' : '1rem' }}">
            {{-- Con `@group($row) … @endgroup` la vista pinta lo que encabeza:
                 el retrato de la persona, el logotipo del banco. Sin bloque, el
                 icono de la columna, que es lo que sirve para la mayoría. --}}
            @isset($zygma-table_grupo)
                {{ $zygma-table_grupo($row, $group) }}
            @elseif ($group->iconName())
                @svg($group->iconName(), 'size-4 shrink-0 text-content-subtle', ['aria-hidden' => 'true'])
            @endisset

            <span class="truncate text-sm font-semibold text-content">
                {{ $rotuloDelGrupo ?: __('zygma-tables::table.group.empty') }}
            </span>

            @if ($totalDelGrupo !== null)
                <span class="shrink-0 text-xs text-content-subtle">
                    {{ trans_choice('zygma-tables::table.group.count', $totalDelGrupo, ['count' => $totalDelGrupo]) }}
                </span>
            @endif
        </span>
    </td>
</tr>
