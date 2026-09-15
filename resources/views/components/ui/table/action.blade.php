@props([
    'icon',
    'label',
    'danger' => false,
    'href'   => null,
    // El nombre accesible, cuando tiene que decir MÁS que el rótulo. Ver la
    // nota de abajo: por defecto los dos son `label`, y separarlos es la
    // excepción, no la regla.
    'aria'   => null,
])


{{--
    Una acción de fila. La declara el módulo; este componente sólo la viste.

    El tooltip nombra la acción y nada más —«Eliminar producto»—. Se probó con
    una segunda línea explicando qué pasaba después y sobraba: en una fila de
    iconos que se leen de un vistazo, un párrafo obliga a detenerse en cada uno.

    Se usa el `x-tooltip` de la librería en lugar del `title` del navegador —que
    tarda un segundo largo en salir, no se puede tematizar y se corta a una
    línea— y en lugar de escribir uno propio, porque ese ya resuelve el
    posicionamiento y el escape del `overflow` de la tabla.

    Ojo con su documentación: la web es de la v4 y aquí corre la v3, que por
    debajo es Tippy. La directiva lee el atributo tal cual y la posición se pide
    con `data-position`. No hay atributo de retardo.

    `href` la convierte en enlace: editar navega, no ejecuta.

    **El rótulo visible y el nombre accesible pueden separarse** (LDT-46). En el
    modo `menu` el rótulo se pinta desde `data-rotulo`, y el `aria-label` se
    queda para lo que un lector de pantalla necesita oír y la pantalla no tiene
    sitio de escribir:

        <x-ui.table.action
            icon="lucide-mail"
            label="Sin correo guardado"
            aria="No se puede invitar · esta cuenta no tiene correo" />

    Sin `aria`, los dos son `label` y no hay nada que declarar. Se separan
    cuando el motivo de un botón no cabe en su nombre — un control deshabilitado
    que tiene que explicar por qué lo está.
--}}

@php
    $base = 'flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-lg transition-colors duration-100';
    $color = $danger
        ? 'text-content-subtle hover:bg-danger/10 hover:text-danger'
        : 'text-content-muted hover:bg-panel-alt hover:text-content';
@endphp

@if ($href)
    <a
        href="{{ $href }}"
        wire:navigate
        {{-- Lo cuenta `<x-ui.table.actions>` para decidir si el grupo cabe a la
             vista o se colapsa en menú: las del slot sólo se conocen ya
             renderizadas, así que se cuentan en el HTML (LDT-38). --}}
        data-accion-de-fila
        data-rotulo="{{ $label }}"
        x-tooltip="{{ $label }}"
        aria-label="{{ $aria ?? $label }}"
        {{ $attributes->class([$base, $color]) }}
    >
        @svg($icon, 'size-4 shrink-0')
    </a>
@else
    <button
        type="button"
        data-accion-de-fila
        data-rotulo="{{ $label }}"
        x-tooltip="{{ $label }}"
        aria-label="{{ $aria ?? $label }}"
        {{ $attributes->class([$base, $color]) }}
    >
        @svg($icon, 'size-4 shrink-0')
    </button>
@endif
