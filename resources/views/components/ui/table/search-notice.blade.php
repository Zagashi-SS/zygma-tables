@props([
    'options' => [],
    'selected' => [],
    // `bare`: en las pieles a sangre el aviso es una franja más, con su filete
    // y sin márgenes, no un párrafo suelto sobre el fondo.
    'bare' => false,
])

{{--
    El aviso de en qué columnas se está buscando.

    Aparece **sólo cuando el ámbito está acotado**: decir «buscando en todas»
    cuando es lo que se espera es una línea de ruido permanente, y una línea que
    siempre dice lo mismo se deja de leer — con lo que el día que diga otra cosa
    tampoco se lee.

    Vive fuera del control y no dentro, que es el punto: dentro habría que
    abrirlo para saber a qué se está acotando, y entonces el ámbito volvería a
    ser un modo escondido capaz de devolver «ningún registro coincide» sobre algo
    que sí existe.
--}}

@php
    $acotado = $selected !== [] && count($selected) < count($options);

    // En el orden en que se declararon las columnas, no en el que se marcaron:
    // el aviso tiene que leerse igual que la cabecera de la tabla.
    $nombres = collect($options)
        ->filter(fn (array $o): bool => in_array($o['index'], $selected, true))
        ->pluck('label')
        ->all();
@endphp

@if ($acotado)
    <p aria-live="polite" @class([
        'flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-content-muted',
        'mb-3 mt-1' => ! $bare,
        'border-b border-line bg-panel-alt/40 px-4 py-1.5' => $bare,
    ])>
        @svg('lucide-search', 'size-3.5 shrink-0 text-content-subtle')

        <span>
            {{ __('zygma-tables::table.scope.searching_in') }}
            <span class="font-medium text-content">{{ \Illuminate\Support\Arr::join($nombres, ', ', __('zygma-tables::table.scope.and')) }}</span>
        </span>

        <span class="text-content-subtle" aria-hidden="true">·</span>

        <button
            type="button"
            wire:click="clearSearchScope"
            class="cursor-pointer rounded text-primary-600 underline-offset-2 transition-colors hover:underline dark:text-primary-400"
        >
            {{ __('zygma-tables::table.scope.reset') }}
        </button>
    </p>
@endif
