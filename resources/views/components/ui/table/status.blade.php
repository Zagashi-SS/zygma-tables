{{--
    Selector de universo: activos · eliminados · todos.

    NO es un filtro y por eso no vive en el panel de filtros: un filtro acota el
    conjunto, esto cambia de qué conjunto se está hablando. Mezclarlo con los
    filtros hace que «cuántos tengo» deje de tener respuesta visual.

    `show` es `canRestore()`: sin permiso de restaurar no hay selector y sólo se
    ven los activos, porque enseñar filas que el usuario no puede tocar es ruido.
    El componente sólo se pinta; quien decide es `HasSoftDeletes::applyStatus()`.
--}}
@props([
    'show' => false,
    'current' => 'activos',
    'dense' => false,
])

@if ($show)
    <div @class([
        'zygma-table-estado inline-flex items-center gap-0.5 rounded-lg border border-line bg-panel p-0.5',
        // En una barra donde todo mide 32px de alto, el tamaño de la vista de
        // página deja el grupo un punto más alto que sus vecinos.
        'py-0' => $dense,
    ])>
        @foreach (['activos', 'eliminados', 'todos'] as $option)
            <button
                type="button"
                wire:click="$set('status', '{{ $option }}')"
                @class([
                    'cursor-pointer rounded-md text-sm transition-colors',
                    'px-3 py-1.5' => ! $dense,
                    'px-2.5 py-1' => $dense,
                    'bg-primary-50 font-medium text-primary-600 dark:bg-primary-950 dark:text-primary-400' => $current === $option,
                    'text-content-muted hover:bg-panel-alt hover:text-content' => $current !== $option,
                ])
            >
                {{ __("table.status.{$option}") }}
            </button>
        @endforeach
    </div>
@endif
