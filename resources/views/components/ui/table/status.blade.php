{{--
    Selector de universo: activos · eliminados · todos, o los que dé la app.

    NO es un filtro y por eso no vive en el panel de filtros: un filtro acota el
    conjunto, esto cambia de qué conjunto se está hablando. Mezclarlo con los
    filtros hace que «cuántos tengo» deje de tener respuesta visual.

    Los universos son de la app (LDT-127): `options` es una lista, o
    `valor => rótulo`, y se pueden mezclar. Lo que va sin rótulo se lee de
    `table.status.{valor}`. Así la app de origen enseña «Mis contactos · Archivados»
    sin que el motor sepa qué es archivar.

    `show` también lo decide la app. Lo normal es `canRestore()`: sin permiso de
    restaurar sólo se ven los activos, porque enseñar filas que el usuario no
    puede tocar es ruido. El componente sólo se pinta; quien acota la consulta
    es `HasSoftDeletes::applyStatus()`.
--}}
@props([
    'show' => false,
    'current' => 'activos',
    'dense' => false,
    'options' => ['activos', 'eliminados', 'todos'],
])

@php
    // Una entrada sin rótulo llega con clave numérica: su valor es el universo.
    $options = collect($options)->mapWithKeys(fn (string $rotulo, int|string $clave): array => is_int($clave) ? [$rotulo => __("table.status.{$rotulo}")] : [$clave => $rotulo]);
@endphp

@if ($show)
    {{-- El alto lo pone el marco y los botones lo llenan: medido desde dentro,
         el padding del botón más el del marco dejaban el grupo en 38px, el
         único control más alto que el botón delgado de la franja (LDT-58). --}}
    <div @class([
        'zygma-table-estado inline-flex items-stretch gap-0.5 border border-line bg-panel p-0.5',
        'h-8 rounded-lg' => ! $dense,
        'h-7 rounded-md' => $dense,
    ])>
        @foreach ($options as $option => $rotulo)
            <button
                type="button"
                wire:click="$set('status', '{{ $option }}')"
                @class([
                    'flex cursor-pointer items-center transition-colors',
                    'rounded-md px-2.5 text-sm' => ! $dense,
                    'rounded px-2 text-[13px]' => $dense,
                    'bg-primary-50 font-medium text-primary-600 dark:bg-primary-950 dark:text-primary-400' => $current === $option,
                    'text-content-muted hover:bg-panel-alt hover:text-content' => $current !== $option,
                ])
            >
                {{ $rotulo }}
            </button>
        @endforeach
    </div>
@endif
