{{--
    Una fila de un desplegable.

    La cápsula del hover va con margen dentro del panel, no de canto a canto:
    con las esquinas del panel redondeadas a 12px, un hover cuadrado se sale
    visualmente por las cuatro puntas.

    `danger` no espera al hover para teñirse. Un «Eliminar» que sólo se ve rojo
    cuando ya tienes el puntero encima avisa tarde.
--}}
@props([
    'icon' => null,
    'danger' => false,
])

<button
    type="button"
    role="menuitem"
    {{ $attributes->class([
        'mx-1 flex w-[calc(100%-0.5rem)] cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-left text-sm transition-colors',
        'focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-inset focus-visible:ring-primary-500',
        'text-content-muted hover:bg-panel-alt hover:text-content' => ! $danger,
        'text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40' => $danger,
    ]) }}
>
    @if ($icon)
        <x-dynamic-component :component="$icon" class="size-4 shrink-0" />
    @endif

    {{-- Sin envolver: hay filas que son sólo texto y otras que traen su propia
         casilla o su candado, y meterlas todas en un `<span>` truncado partía
         las segundas. --}}
    {{ $slot }}
</button>
