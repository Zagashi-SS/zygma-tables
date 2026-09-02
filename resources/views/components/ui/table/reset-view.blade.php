{{--
    Devuelve la tabla a como la entregó el código: todas las columnas visibles,
    en el orden y con el ancho que declara `columns()`, y sólo las fijadas que
    el código fijó.

    Sólo aparece cuando hay algo que deshacer. Un botón permanente de
    «restablecer» junto al de crear compite por la atención con la acción
    principal y, mientras no hayas tocado nada, no significa nada.

    Es una acción y no cuatro porque el usuario no distingue entre «he escondido
    columnas», «he movido anchos» y «he cambiado el orden»: lo que quiere es
    volver a como estaba.
--}}
@props([
    'show' => false,
    'dense' => false,
    // `bare`: en la piel a sangre el botón es una celda más de la franja.
    'bare' => false,
])

@if ($show)
    <button
        type="button"
        wire:click="resetTableView"
        title="{{ __('zygma-tables::table.reset_view_hint') }}"
        @class([
            'cursor-pointer items-center gap-1.5 text-sm text-content-muted transition-colors hover:text-content focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500',
            'flex h-full shrink-0 border-r border-line px-3.5 hover:bg-panel-alt' => $bare,
            'inline-flex shrink-0 rounded-lg border border-line bg-panel hover:border-primary-400' => ! $bare,
            'px-3 py-1' => ! $bare && $dense,
            'px-3 py-2' => ! $bare && ! $dense,
        ])
    >
        @svg('lucide-list-restart', 'size-4')
        {{ __('zygma-tables::table.reset_view') }}
    </button>
@endif
