{{--
    La franja de bandejas, primera de la card.

    Cada una es un conjunto distinto con sus columnas y sus acciones, no el
    mismo recortado — por eso son pestañas y no un filtro más.

    La activa se marca por tres vías que dicen lo mismo: **un fondo tenue** que
    la separa del resto de la franja, el filete inferior y el color del
    contenido. Sólo con el filete había que buscarlo con la vista; con el fondo,
    la pestaña abierta se ve de reojo — que es lo que se le pide a un indicador
    de «dónde estoy».

    El filete de la activa se pinta **sobre** el borde inferior de la franja, no
    debajo: así se lee como que la pestaña abre la caja de abajo, que es de lo
    que va la metáfora.

    **La franja no lleva margen lateral y las pestañas se tocan**, para que la
    primera llegue hasta la esquina de la card: con el `px-2` de antes, su fondo
    dejaba un canal muerto a la izquierda y la esquina se veía partida. Como la
    card recorta con `overflow-hidden`, el redondeo se lo aplica ella y aquí no
    hay que declarar ninguno.

    Va en un `<nav>` con `aria-current` en la activa. Sin eso, un lector de
    pantalla oye cuatro enlaces seguidos sin saber cuál está abierto.
--}}
@props(['tabs', 'current'])

<nav class="flex shrink-0 items-stretch overflow-x-auto border-b border-line" aria-label="Bandejas">
    @foreach ($tabs as $clave => $bandeja)
        @php $activa = $clave === $current; @endphp

        <button
            type="button"
            wire:click="$set('tab', '{{ $clave }}')"
            @if ($activa) aria-current="page" @endif
            @class([
                'relative -mb-px inline-flex cursor-pointer items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3 text-sm transition-colors',
                'border-primary-500 bg-primary-50/60 font-medium text-content dark:bg-primary-950/40' => $activa,
                'border-transparent text-content-muted hover:bg-panel-alt/60 hover:text-content' => ! $activa,
            ])
        >
            <x-dynamic-component :component="$bandeja['icon']" @class([
                'size-4',
                'text-primary-500' => $activa,
                'text-content-subtle' => ! $activa,
            ]) />

            {{ $bandeja['label'] }}
        </button>
    @endforeach
</nav>
