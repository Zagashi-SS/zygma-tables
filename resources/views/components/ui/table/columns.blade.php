{{--
    Selector de columnas visibles.

    Lista todas las declaradas, incluidas las que no se pueden ocultar: verlas
    con la casilla fija explica por qué no se pueden quitar mejor que
    esconderlas del menú, que sólo deja la duda de si faltan.

    El panel, el posicionamiento y la transición son los de
    `<x-ui.table.dropdown>`: este menú y el de masivas abren igual porque son la
    misma pieza.
--}}
@props([
    'headers',
    'dense' => false,
    // `bare`: sin caja propia, para la piel a sangre, donde el control es la
    // celda y la división la marca el filete. Copia la forma del botón de
    // filtros de esa barra: dos botones que hacen lo mismo —abrir un panel—
    // tienen que verse igual.
    'bare' => false,
])

@php
    $ocultas = count(array_filter($headers, fn (array $h): bool => $h['hidden'] ?? false));
@endphp

<x-ui.table.dropdown :width="224" :label="__('zygma-tables::table.columns')" :class="'zygma-table-accion '.($bare ? 'flex' : '')">
    <x-slot:trigger>
        <button
            type="button"
            @click="toggle($el)"
            aria-haspopup="menu"
            :aria-expanded="open.toString()"
            :class="open || @js($ocultas > 0)
                ? '{{ $bare ? 'bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400' : 'border-primary-500 bg-primary-50 text-primary-600 dark:bg-primary-950 dark:text-primary-400' }}'
                : '{{ $bare ? 'text-content-muted hover:bg-panel-alt hover:text-content' : 'border-line bg-panel text-content-muted hover:bg-panel-alt hover:text-content' }}'"
            @class([
                'relative cursor-pointer items-center gap-1.5 transition-colors',
                'flex h-full shrink-0 border-r border-line px-3.5 text-sm' => $bare,
                'inline-flex border' => ! $bare,
                // Botón delgado (LDT-58): 32px, y 28px en la piel densa.
                'h-7 rounded-md px-2 text-[13px]' => ! $bare && $dense,
                'h-8 rounded-lg px-2.5 text-sm' => ! $bare && ! $dense,
            ])
        >
            <x-ui.table.hint :text="__('zygma-tables::table.columns_hint')" />
            @svg('lucide-columns-3', $bare ? 'size-4' : 'size-3.5 stroke-[1.5]')
            <span class="zygma-table-rotulo-boton">{{ __('zygma-tables::table.columns') }}</span>
            @if ($ocultas)
                <span @class([
                    'text-xs font-medium',
                    // Gris: el borde y el tinte del botón ya dicen que hay columnas
                    // ocultas; la cifra solo cuenta cuántas (LDT-58).
                    'rounded-full bg-panel-alt px-1.5 text-content-muted' => ! $bare,
                    'flex size-1.5 rounded-full bg-primary-500 text-transparent' => $bare,
                ])>{{ $ocultas }}</span>
            @endif
        </button>
    </x-slot:trigger>

    <div class="max-h-80 overflow-y-auto py-1">
        @foreach ($headers as $header)
            @php
                $bloqueada = $header['locked'] ?? false;
                $visible = ! ($header['hidden'] ?? false);
            @endphp

            {{-- El `wire:click` va siempre: el botón bloqueado no lo dispara por
                 `disabled`, y `toggleColumn()` vuelve a comprobar el candado en
                 el servidor de todas formas.

                 Aquí sólo se decide qué columnas se ven. Fijarlas se hace desde
                 el chinche de su propia cabecera: dos sitios para lo mismo
                 obligan a probar los dos para saber cuál usa la gente. --}}
            <x-ui.table.menu-item
                wire:click="toggleColumn('{{ $header['index'] }}')"
                :disabled="$bloqueada"
                @class(['cursor-default text-content-subtle hover:bg-transparent hover:text-content-subtle' => $bloqueada])
            >
                <span @class([
                    'flex size-4 shrink-0 items-center justify-center rounded border',
                    'border-primary-500 bg-primary-500 text-white' => $visible,
                    'border-line' => ! $visible,
                    'opacity-60' => $bloqueada,
                ])>
                    @if ($visible)
                        @svg('lucide-check', 'size-3')
                    @endif
                </span>

                @if ($header['icon'] ?? null)
                    @svg($header['icon'], 'size-3.5 shrink-0 opacity-70')
                @endif
                <span class="truncate">{{ $header['label'] ?: __('zygma-tables::table.column_actions') }}</span>

                @if ($bloqueada)
                    @svg('lucide-lock', 'ml-auto size-3 shrink-0 text-content-subtle')
                @endif
            </x-ui.table.menu-item>


        @endforeach
    </div>

    @if ($ocultas)
        <button
            type="button"
            wire:click="showAllColumns"
            class="flex w-full cursor-pointer items-center gap-1.5 border-t border-line px-3 py-2 text-sm text-content-muted transition-colors hover:bg-panel-alt hover:text-content"
        >
            @svg('lucide-rotate-ccw', 'size-3.5')
            {{ __('zygma-tables::table.columns_reset') }}
        </button>
    @endif
</x-ui.table.dropdown>
