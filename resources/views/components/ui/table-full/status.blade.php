{{--
    Variante «full»: el selector de universo, con su nombre delante.

    La etiqueta va en línea y no encima: apilarla obligaba a la franja entera a
    crecer para una palabra, y en una barra de herramientas el rótulo en
    mayúsculas con tracking es vocabulario de formulario, no de barra.

    Sigue sin ser un filtro: un filtro acota el conjunto, esto cambia de qué
    conjunto se habla. Por eso vive en la barra y no en el panel.

    Los universos, como en la card: `options`, de la app (LDT-127).

    El rótulo se recorta y los botones no: es el único texto prescindible de la
    franja, y sin eso el desborde se lo comía el botón de crear (LDT-20).
--}}
@props([
    'show' => false,
    'current' => 'activos',
    'label' => null,
    'options' => ['activos', 'eliminados', 'todos'],
])

@php
    // Una entrada sin rótulo llega con clave numérica: su valor es el universo.
    $options = collect($options)->mapWithKeys(fn (string $rotulo, int|string $clave): array => is_int($clave) ? [$rotulo => __("table.status.{$rotulo}")] : [$clave => $rotulo]);
@endphp

@if ($show)
    <div class="flex min-w-0 items-center gap-2">
        <span class="truncate text-xs text-content-subtle" title="{{ $label ?? __('zygma-tables::table.status_label') }}">{{ $label ?? __('zygma-tables::table.status_label') }}</span>

        <div class="flex shrink-0 items-center gap-0.5">
            @foreach ($options as $option => $rotulo)
                <button
                    type="button"
                    wire:click="$set('status', '{{ $option }}')"
                    @class([
                        'cursor-pointer rounded px-2 py-1 text-xs transition-colors',
                        'bg-primary-50 font-medium text-primary-600 dark:bg-primary-950 dark:text-primary-400' => $current === $option,
                        'text-content-muted hover:bg-panel-alt hover:text-content' => $current !== $option,
                    ])
                >
                    {{ $rotulo }}
                </button>
            @endforeach
        </div>
    </div>
@endif
