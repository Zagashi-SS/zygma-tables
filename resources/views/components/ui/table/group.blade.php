{{--
    Selector de agrupamiento (LDT-44).

    Lista las columnas que declaran `groupable()`, más «sin agrupar» arriba,
    que es el estado de partida y por eso encabeza en lugar de esconderse al
    final.

    Es un desplegable y no un interruptor porque hay más de un atributo por el
    que agrupar: en un catálogo de cuentas se quiere ver por persona y también
    por banco, y un botón de encendido solo cubre el caso de uno.

    Comparte panel y disparador con el selector de columnas: los dos abren un
    menú de preferencias de vista, y dos piezas que hacen lo mismo tienen que
    verse igual.
--}}
@props([
    'columns',
    'active' => '',
    'dense' => false,
    'bare' => false,
])

@php
    $activa = collect($columns)->firstWhere('index', $active);
@endphp

<x-ui.table.dropdown :width="224" :label="__('zygma-tables::table.group.label')" :class="'zygma-table-accion '.($bare ? 'flex' : '')">
    <x-slot:trigger>
        <button
            type="button"
            @click="toggle($el)"
            aria-haspopup="menu"
            :aria-expanded="open.toString()"
            :class="open || @js($activa !== null)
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
            <x-ui.table.hint :text="__('zygma-tables::table.group.hint')" />
            @svg('lucide-group', $bare ? 'size-4' : 'size-3.5 stroke-[1.5]')
            <span class="zygma-table-rotulo-boton">{{ __('zygma-tables::table.group.label') }}</span>
            {{-- Con agrupamiento puesto, el disparador dice POR QUÉ y no solo
                 que lo hay: es la diferencia entre saber qué estás viendo y
                 tener que abrir el menú para averiguarlo. --}}
            @if ($activa)
                <span class="zygma-table-rotulo-boton truncate text-xs font-medium">· {{ $activa['label'] }}</span>
            @endif
        </button>
    </x-slot:trigger>

    <div class="max-h-80 overflow-y-auto py-1">
        <x-ui.table.menu-item wire:click="$set('groupBy', '')">
            <span @class([
                'flex size-4 shrink-0 items-center justify-center rounded-full border',
                'border-primary-500 bg-primary-500 text-white' => $active === '',
                'border-line' => $active !== '',
            ])>
                @if ($active === '')
                    @svg('lucide-check', 'size-3')
                @endif
            </span>
            <span class="truncate">{{ __('zygma-tables::table.group.none') }}</span>
        </x-ui.table.menu-item>

        @foreach ($columns as $column)
            <x-ui.table.menu-item wire:click="$set('groupBy', '{{ $column['index'] }}')">
                <span @class([
                    'flex size-4 shrink-0 items-center justify-center rounded-full border',
                    'border-primary-500 bg-primary-500 text-white' => $active === $column['index'],
                    'border-line' => $active !== $column['index'],
                ])>
                    @if ($active === $column['index'])
                        @svg('lucide-check', 'size-3')
                    @endif
                </span>

                @if ($column['icon'] ?? null)
                    @svg($column['icon'], 'size-3.5 shrink-0 opacity-70')
                @endif
                <span class="truncate">{{ $column['label'] }}</span>
            </x-ui.table.menu-item>
        @endforeach
    </div>
</x-ui.table.dropdown>
