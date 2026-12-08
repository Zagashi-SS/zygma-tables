{{--
    Un filtro, pintado a partir de lo que el propio filtro declara (LDT-40).

    Existe para que ninguna vista tenga que escribir el control a mano. Antes,
    cada piel repetía por cada filtro un `<x-ui.table.filter-select>` con su
    rótulo, su `wire:model` y sus opciones —los tres ya declarados en el
    componente—, y una vista que NO es una tabla ni siquiera tenía dónde
    escribirlos.

    Sigue habiendo un solo tipo de filtro: esto no elige por él, sólo pinta lo
    que declaró. Un filtro sin control descrito no se pinta aquí, porque
    entonces lo pinta la vista y eso es exactamente lo que el motor no debe
    decidirle.
--}}
@props(['filter', 'dense' => false])

@php
    $propiedad = $filter->property();
@endphp

@if ($filter->control() === 'select')
    <x-ui.table.filter-select
        :label="$filter->label"
        :options="$filter->options()"
        :placeholder="$filter->placeholder() ?: __('zygma-tables::table.filters')"
        :dense="$dense"
        wire:model.live="{{ $propiedad }}"
    />
@elseif ($filter->control() === 'toggle')
    {{-- Puesto o sin poner, y nada más: apagarlo es dejar de filtrar, no
         filtrar por lo contrario. Por eso el valor que manda es `''` y no un
         `false`, que `Filter::isEmpty()` no cuenta como vacío. --}}
    <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-content">
        <input
            type="checkbox"
            wire:model.live="{{ $propiedad }}"
            value="1"
            class="form-checkbox size-4 cursor-pointer rounded border-content-subtle bg-panel text-primary-500 checked:border-primary-500 hover:border-primary-400"
        />
        {{ $filter->label }}
    </label>
@endif
