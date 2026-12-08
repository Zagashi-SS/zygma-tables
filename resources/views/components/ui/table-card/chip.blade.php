{{--
    Una chapa de filtro puesto: «Estado: Inactivos ×».

    El campo va atenuado y el valor en el color del contenido: lo que cambia
    entre una chapa y otra es el valor, y es lo que el ojo busca al repasar la
    fila. Con los dos al mismo peso hay que leer las dos mitades de cada una.

    La ✕ es un botón aparte y no toda la chapa: pulsar el cuerpo debería llevar
    al filtro, no quitarlo. Hoy no lleva a ningún sitio —el panel se abre desde
    la barra— así que el cuerpo no es pulsable, y sólo actúa lo que dice que
    actúa.
--}}
@props([
    'label',
    'value',
])

<span class="inline-flex items-center gap-1.5 rounded-lg border border-line bg-panel-alt py-1 pl-2.5 pr-1 text-xs">
    <span class="text-content-muted">{{ $label }}:</span>
    <span class="font-medium text-content">{{ $value }}</span>

    <button
        type="button"
        {{ $attributes }}
        class="cursor-pointer rounded p-0.5 text-content-subtle transition-colors hover:bg-panel hover:text-content"
        {{-- «Quitar el filtro X» y no «Limpiar filtros X», que suena a quitarlos
             todos: es la misma frase que la ✕ de `filter-select` (LDT-115). --}}
        aria-label="{{ __('zygma-tables::table.clear_one', ['filter' => $label]) }}"
    >
        @svg('lucide-x', 'size-3')
    </button>
</span>
