{{--
    Una acción masiva con parámetros, en su propio panel (LDT-18).

    Es la variante de página de `<x-ui.table-full.bulk-form>`: mismo contenido y
    mismo comportamiento, con la caja de esta piel. Aquí los controles viven en
    tarjetas —mírala al lado de `<x-ui.table.filters>`, que es su vecina de
    arriba— así que ésta también la lleva: borde, esquinas y sombra, separada
    del resto por su margen. En la piel a sangre, donde nada flota, la misma
    pieza es una franja pegada a las de al lado.

    **Por qué una sola acción y no las siete apiladas.** El panel apilable se
    montó y se midió: 455px de alto que dejaban la tabla en cinco filas,
    «Aplicar 8 prod.» repetido siete veces hasta volverse textura, cuatro huecos
    de campo vacíos, y un botón que decía «Aplicar» sin decir qué — dos lecturas
    por fila donde el menú necesita una. Los filtros se apilan porque se
    combinan; las acciones son excluyentes, y apilarlas sólo invita a pulsar
    dos.

    El alcance va en una frase y no en una insignia: «Vas a cambiar el precio de
    8 productos» se entiende sin recomponer nada, y ése fue el criterio con el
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
    x-transition:enter-start="opacity-0 -translate-y-2"
    x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:leave="transition ease-in duration-100"
    x-transition:leave-start="opacity-100 translate-y-0"
    x-transition:leave-end="opacity-0 -translate-y-2"
    x-cloak
    class="mb-4 shrink-0 overflow-hidden rounded-lg border border-line bg-panel shadow-sm"
>
    <div class="flex items-center justify-between border-b border-line bg-panel-alt px-4 py-2.5">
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

        {{-- Cerrar es un escape, no una acción: sin él, abrir el panel por error
             deja al usuario buscando cómo deshacerlo en el menú. --}}
        <button type="button" x-on:click="abierto = false"
            class="cursor-pointer rounded p-1 text-content-subtle transition-colors hover:bg-panel hover:text-content"
            aria-label="{{ __('zygma-tables::table.dialog.cancel') }}">
            @svg('lucide-x', 'size-4')
        </button>
    </div>

    <div class="p-4">
        @if ($scope)
            <p class="mb-3 text-sm text-content-muted">{{ $scope }}</p>
        @endif

        {{-- Los campos van sin etiqueta visible, como los filtros de esta piel:
             el rótulo de arriba y el placeholder ya dicen de qué se trata, y
             repetirlo en un tercer sitio sólo añade una línea. El nombre llega
             al lector de pantalla por el `aria-label` del control. --}}
        <div class="flex flex-wrap items-end gap-3">
            {{ $slot }}

            <button
                type="button"
                wire:click="{{ $action }}"
                @class([
                    'inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                    'bg-red-600 text-white hover:bg-red-700' => $danger,
                    // 600 y no 500: el blanco sobre 500 da 3.76 en la app de origen,
                    // por debajo de AA, y sobre 600 da 5.15. Es el relleno del
                    // botón de zygma-ui, que también oscurece al pasar por
                    // encima en vez de aclarar (LDT-116).
                    'bg-primary-600 text-white hover:bg-primary-700' => ! $danger,
                ])
            >
                {{ $submit }}
            </button>
        </div>
    </div>
</div>
