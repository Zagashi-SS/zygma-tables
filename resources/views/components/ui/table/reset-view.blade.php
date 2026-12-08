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
            'cursor-pointer items-center gap-1.5 text-content-muted transition-colors hover:text-content focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500',
            'flex h-full shrink-0 border-r border-line px-3.5 text-sm hover:bg-panel-alt' => $bare,
            'inline-flex shrink-0 border border-line bg-panel hover:border-primary-400' => ! $bare,
            'h-7 rounded-md px-2 text-[13px]' => ! $bare && $dense,
            'h-8 rounded-lg px-2.5 text-sm' => ! $bare && ! $dense,
        ])
    >
        @svg('lucide-list-restart', $bare ? 'size-4' : 'size-3.5 stroke-[1.5]')
        {{ __('zygma-tables::table.reset_view') }}
    </button>
@endif
