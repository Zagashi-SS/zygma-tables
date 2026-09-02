{{--
    Variante «full»: la franja inferior, a sangre.

    El conteo pega contra la barra lateral y el paginador contra el borde
    opuesto. Sin filetes entre ellos: aquí no hay controles que agrupar, sólo
    dos extremos de la misma frase, y el borde superior ya cierra la tabla.

    En medio va el pie del sistema. Esta pantalla apaga el del layout para
    llegar al borde, así que el copyright se quedaba sin sitio: en vez de
    perderlo, viaja aquí, en el hueco que de todas formas sobraba. Se apaga con
    `:brand="false"` para quien no lo quiera, y desaparece solo por debajo de
    `lg`, donde el ancho es de la tabla.
--}}
@props([
    'rows',
    'options' => [25, 50, 100, 200],
    'entity' => null,
    'brand' => true,
])

{{-- Sin resultados no se pinta: un «mostrar 25» y un paginador de una página
     sobre una tabla vacía no ofrecen nada que decidir, y le quitan sitio al
     estado vacío, que es lo único que hay que leer ahí. --}}
@if ($rows->total() > 0)
<div class="zygma-table-full-footer flex h-12 shrink-0 items-stretch justify-between border-t border-line bg-canvas">

    <label class="flex items-center gap-2 px-4 text-sm text-content-muted">
        <span class="shrink-0">{{ __('zygma-tables::table.showing') }}</span>

        {{-- `appearance-none` y sin caja: la flecha del select nativo la pinta
             el sistema operativo, que no conoce el tema. --}}
        <span class="relative inline-flex">
            <select
                wire:model.live="quantity"
                class="cursor-pointer appearance-none rounded-md bg-transparent py-1 pl-2 pr-7 text-sm text-content tabular-nums transition-colors hover:bg-panel-alt focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500"
            >
                @foreach ($options as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </select>
            <span class="pointer-events-none absolute inset-y-0 right-2 flex items-center">
                @svg('lucide-chevron-down', 'size-3.5 text-content-subtle')
            </span>
        </span>

        <span class="shrink-0 tabular-nums">
            {{ __('zygma-tables::table.of') }}
            <span class="font-medium text-content">{{ \Illuminate\Support\Number::format($rows->total(), locale: app()->getLocale()) }}</span>
            {{ $entity ?? __('zygma-tables::table.records') }}
        </span>
    </label>

    @if ($brand)
        <div class="hidden items-center gap-1.5 px-4 text-xs text-content-subtle lg:flex">
            <span>© {{ date('Y') }}</span>
            <span class="font-medium text-content-muted">{{ \App\Models\Setting::get('app_name', config('app.name')) }}</span>

            @if (config('app.developer'))
                <span aria-hidden="true">·</span>
                <span>{{ __('settings.developed_with') }}</span>
                @svg('lucide-heart', 'size-3 fill-red-500 text-red-500')
                <span class="font-medium text-content-muted">{{ config('app.developer') }}</span>
            @endif
        </div>
    @endif

    <div class="flex items-stretch">
        {{ $rows->links('zygma-tables::pagination.zygma-table') }}
    </div>
</div>
@endif
