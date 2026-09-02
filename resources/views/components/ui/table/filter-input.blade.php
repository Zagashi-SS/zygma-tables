{{--
    Campo de texto de filtro.

    Trae su propia X, que devuelve el filtro a su valor por defecto: limpiar de
    uno en uno es lo que el usuario quiere la mayoría de las veces —acaba de
    escribir en el que no era—, y el botón de la cabecera sólo sabe con todos.

    El hueco de la X existe siempre (`pr-9`), tenga valor o no: reservarlo es lo
    que evita que el texto se desplace cuando aparece.

    El nombre de la propiedad sale del `wire:model`, así que el componente no
    necesita que se lo digan dos veces.
--}}
@props(['label', 'placeholder' => '', 'icon' => null])

@php $property = $attributes->whereStartsWith('wire:model')->first() ?? ''; @endphp

<div class="flex w-64 flex-col gap-2">
    <label class="text-xs font-medium text-content-muted">{{ $label }}</label>

    <div class="relative" x-data="{ valor: $wire.entangle('{{ $property }}').live }">
        @if ($icon)
            @svg($icon, 'pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-content-subtle')
        @endif

        <input
            {{ $attributes->merge(['type' => 'text']) }}
            placeholder="{{ $placeholder }}"
            class="{{ $icon ? 'pl-10' : 'pl-3' }} w-full cursor-text rounded-lg border border-line bg-panel py-2 pr-9 text-sm text-content placeholder-content-subtle focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 dark:bg-panel"
        />

        <button
            type="button"
            x-show="valor"
            x-cloak
            wire:click="clearFilter('{{ $property }}')"
            aria-label="{{ __('zygma-tables::table.clear_one', ['filter' => $label]) }}"
            title="{{ __('zygma-tables::table.clear_one', ['filter' => $label]) }}"
            class="absolute right-2 top-1/2 flex -translate-y-1/2 cursor-pointer items-center rounded p-1 text-content-subtle transition-colors hover:bg-panel-alt hover:text-content"
        >
            @svg('lucide-x', 'size-3.5')
        </button>
    </div>
</div>
