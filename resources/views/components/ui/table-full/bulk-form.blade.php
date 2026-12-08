{{--
    Variante «full» del panel de una acción masiva con parámetros (LDT-18).

    Misma forma que `<x-ui.table-full.filters>` y por el mismo motivo: en esta
    piel nada flota ni se despega. Es una franja más entre los controles y los
    datos —a sangre, con su borde inferior y el fondo tenue— que empuja la tabla
    hacia abajo; y como la tabla tiene su propio scroll, lo que se acorta es el
    área de datos, no la página.

    Tres líneas, de arriba abajo:

      1. **Qué vas a hacer**, con su icono, a todo el ancho. Es el rótulo de la
         franja, no un título de tarjeta.
      2. **A qué le va a pasar**, en una frase.
      3. **El formulario**, corto: el campo y el botón que lo ejecuta, nada más.

    Por qué el mensaje y no una insignia con el número: «Vas a cambiar el precio
    de 8 productos» se entiende sin recomponer nada, y ése era el criterio con el
    que LDT-18 se decidió.

    Se abre por evento de window —`bulk-open` con su nombre— porque el menú que
    lo dispara vive dentro de un dropdown que se teleporta a `#app-root`: el
    disparador acaba fuera del árbol, y una variable compartida de Alpine no
    llega. Se cierra cuando la acción termina bien (`bulk-done`), nunca al
    pulsar: cerrarlo antes se lleva por delante el mensaje de validación.
--}}
@props([
    'name',
    'title',
    'scope' => '',
    'action',
    'submit',
    'icon' => null,
    'danger' => false,
])

<div
    x-data="{ abierto: false }"
    x-on:bulk-open.window="abierto = ($event.detail.panel === '{{ $name }}')"
    x-on:bulk-done.window="abierto = false"
    x-on:keydown.escape.window="abierto = false"
    x-show="abierto"
    x-transition:enter="transition ease-out duration-150"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-cloak
    class="shrink-0 border-b border-line bg-panel-alt/40 px-4 py-3"
>
    {{-- El rótulo, a todo el ancho: la ✕ se va al extremo opuesto en vez de
         pegarse al título, que es como se lee una franja y no una tarjeta. --}}
    <div class="flex w-full items-center justify-between">
        <div class="flex items-center gap-2 text-sm font-medium text-content">
            @if ($icon)
                <x-dynamic-component :component="$icon" @class([
                    'size-3.5',
                    'text-red-500 dark:text-red-400' => $danger,
                    'text-content-subtle' => ! $danger,
                ]) />
            @endif
            {{ $title }}
        </div>

        <button type="button" x-on:click="abierto = false"
            class="flex cursor-pointer items-center rounded-md p-1 text-content-subtle transition-colors hover:bg-panel hover:text-content"
            aria-label="{{ __('zygma-tables::table.dialog.cancel') }}">
            @svg('lucide-x', 'size-3.5')
        </button>
    </div>

    @if ($scope)
        <p class="mt-0.5 text-xs text-content-muted">{{ $scope }}</p>
    @endif

    {{-- El formulario, con la misma altura y el mismo aire que los filtros de
         esta franja: `items-end` y `gap-3`, para que el campo y el botón caigan
         sobre la misma línea de base que un `filter-select` de al lado.

         Los campos van **sin etiqueta visible**, como los filtros de esta piel:
         allí el placeholder ya dice de qué se trata —«Todas las categorías»— y
         aquí lo dice además el rótulo de la franja. Repetirlo en un tercer sitio
         convertía tres líneas en cuatro sin añadir nada. El nombre sigue
         llegando al lector de pantalla por el `aria-label` del control. --}}
    <div class="mt-3 flex flex-wrap items-end gap-3">
        {{ $slot }}

        <button
            type="button"
            wire:click="{{ $action }}"
            @class([
                'inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                'bg-red-600 text-white hover:bg-red-700' => $danger,
                // 600 por contraste, como en `ui/table/bulk-form` (LDT-116).
                'bg-primary-600 text-white hover:bg-primary-700' => ! $danger,
            ])
        >
            {{ $submit }}
        </button>
    </div>
</div>
