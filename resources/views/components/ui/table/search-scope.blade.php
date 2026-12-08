@props([
    'options' => [],
    'selected' => [],
    // `bare`: sin caja propia, para las pieles a sangre, donde cada control es
    // una celda de altura completa y la división la marca el filete. Un botón
    // con borde y radio ahí dentro se lee como algo pegado encima.
    'bare' => false,
    // `dense`: la piel Taller usa controles más bajos que la estándar.
    'dense' => false,
])

{{--
    El selector de columnas del buscador, embebido en el propio campo.

    Va dentro y no al lado por dos razones: el ámbito pertenece a la búsqueda,
    no a la barra, y una tabla ancha ya tuvo problemas de desborde en la franja
    con un control suelto de más (LDT-20).

    **Enseña siempre a qué está acotado**, y ese es todo el punto: un ámbito
    recordado en algún sitio devolvería «ningún registro coincide» sobre algo que
    sí existe, y el usuario no tendría dónde mirar. Aquí la etiqueta lo dice
    antes de que llegue a preguntárselo.

    Tampoco se recuerda entre visitas: acotar la búsqueda es una pregunta sobre
    los datos de ahora, igual que un filtro.
--}}

@php
    // «Todas» es tenerlas todas marcadas, no tener el ámbito vacío: la etiqueta
    // dice lo mismo que las casillas, que es de lo que se trata.
    $total = count($options);
    $marcadas = count($selected);
    $acotado = $marcadas > 0 && $marcadas < $total;

    // La misma casilla que la tabla, para que marcar aquí y marcar una fila se
    // vean como la misma acción.
    $casilla = 'form-checkbox size-4 cursor-pointer rounded border-content-subtle bg-panel text-primary-500 '
        .'checked:border-primary-500 hover:border-primary-400 '
        .'focus:ring-2 focus:ring-primary-500/40 focus:ring-offset-0';
@endphp

<div
    x-data="{
        abierto: false,
        pos: { top: 0, right: 0 },

        alternar(boton) {
            const r = boton.getBoundingClientRect();
            this.pos = { top: r.bottom + 6, right: window.innerWidth - r.right };
            this.abierto = ! this.abierto;
        },
    }"
    @click.outside="abierto = false"
    @keydown.escape.window="abierto = false"
    @class(['flex', 'h-full items-stretch' => $bare, 'items-center' => ! $bare])
>
    {{-- Con caja, la mitad derecha de un control partido: el filete que lo parte
         es su borde izquierdo, no el derecho del campo, porque dos bordes
         contiguos pintan 2px. Mismo recurso que «seleccionar todo» y «masivas»
         (LDT-19).

         A sangre, una celda más de la franja: la copia del botón de filtros de
         esa barra, que hace lo mismo —abrir un panel— y tiene que verse igual. --}}
    <button
        type="button"
        @click="alternar($el)"
        :aria-expanded="abierto.toString()"
        x-tooltip="{{ __('zygma-tables::table.scope.tooltip') }}"
        @class([
            'shrink-0 cursor-pointer items-center gap-1.5 transition-colors',
            'flex h-full border-r border-line px-3.5 text-sm' => $bare,
            'inline-flex border border-line' => ! $bare,
            'h-8 rounded-r-lg px-2.5 text-sm' => ! $bare && ! $dense,
            'h-7 rounded-r-md px-2 text-[13px]' => ! $bare && $dense,
            'font-medium text-primary-600 dark:text-primary-400' => $acotado,
            'bg-primary-50 dark:bg-primary-950' => $acotado && ! $bare,
            'text-content-muted hover:bg-panel-alt hover:text-content' => ! $acotado,
            'bg-panel' => ! $acotado && ! $bare,
        ])
    >
        {{-- Sin etiqueta cuando son todas: «Todas» es el estado esperado y no
             dice nada que el usuario no supusiera, y la barra va justa —fue lo
             que la hizo envolver al añadir este control—. Cuando acota, el
             número; el detalle lo da el aviso de abajo.

             Se lee igual para quien no ve el color: el número aparece o no. --}}
        @svg('lucide-list-filter', $bare ? 'size-3.5 shrink-0' : 'size-3.5 shrink-0 stroke-[1.5]')

        @if ($acotado)
            <span class="tabular-nums">{{ $marcadas }}</span>
        @endif

        <span class="sr-only">
            @if ($acotado)
                {{ trans_choice('zygma-tables::table.scope.narrowed', $marcadas, ['count' => $marcadas]) }}
            @else
                {{ __('zygma-tables::table.scope.all') }}
            @endif
        </span>

        @svg('lucide-chevron-down', 'size-3 shrink-0 opacity-50')
    </button>

    {{-- Teleportado como el resto de paneles flotantes de la tabla: el
         `overflow` del área de datos lo recortaría. --}}
    {{-- `#app-root` si la app lo tiene, si no `body`: ver `dropdown.blade.php` (LDT-145). --}}
    <template x-teleport="#app-root, body:not(:has(#app-root))">
        <div
            x-show="abierto"
            x-cloak
            x-transition:enter="transition duration-100 ease-out"
            x-transition:enter-start="opacity-0 -translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            :style="`position:fixed; top:${pos.top}px; right:${pos.right}px; z-index:60;`"
            class="min-w-[12rem] overflow-hidden rounded-lg border border-line bg-panel py-1 shadow-lg"
        >
            <p class="px-3 py-1.5 text-xs text-content-subtle">{{ __('zygma-tables::table.scope.title') }}</p>

            @foreach ($options as $opcion)
                <label class="flex cursor-pointer items-center gap-2.5 px-3 py-1.5 text-sm text-content hover:bg-panel-alt">
                    <input
                        type="checkbox"
                        wire:click="toggleSearchScope('{{ $opcion['index'] }}')"
                        @checked(in_array($opcion['index'], $selected, true))
                        class="{{ $casilla }}"
                    />
                    <span class="truncate">{{ $opcion['label'] }}</span>
                </label>
            @endforeach

            @if ($acotado)
                <button
                    type="button"
                    wire:click="clearSearchScope"
                    class="mt-1 flex w-full cursor-pointer items-center gap-2 border-t border-line px-3 py-2 text-xs text-content-muted transition-colors hover:bg-panel-alt hover:text-content"
                >
                    @svg('lucide-rotate-ccw', 'size-3.5')
                    {{ __('zygma-tables::table.scope.reset') }}
                </button>
            @endif
        </div>
    </template>
</div>
