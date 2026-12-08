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
@props(['label', 'placeholder' => '', 'icon' => null, 'dense' => false])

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
            @class([
                'w-full cursor-text border border-line bg-panel pr-9 text-content placeholder-content-subtle focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500',
                // 28px en la franja densa, 32 en la normal (LDT-58).
                'h-7 rounded-md text-[13px]' => $dense,
                'h-8 rounded-lg text-sm' => ! $dense,
                'pl-10' => $icon,
                'pl-2' => ! $icon && $dense,
                'pl-2.5' => ! $icon && ! $dense,
            ])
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
