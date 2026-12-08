{{--
    Un filtro de rango: dos extremos, y cualquiera de los dos puede faltar.

    «De 100 en adelante» y «hasta 500» son medias respuestas legítimas —y las
    más usadas—, así que ninguno de los campos es obligatorio y el motor decide
    que el filtro está vacío sólo cuando lo están los dos.

    ── Por qué dos campos y no un deslizador ──

    Un deslizador necesita saber el mínimo y el máximo reales del conjunto para
    colocar sus topes, y eso es otra consulta por render. Además se maneja mal
    con el teclado y no deja escribir una cifra exacta, que es lo que hace quien
    ya sabe lo que busca. Dos campos numéricos se teclean, se pegan y se leen.

    ── La unidad va DENTRO del campo, y los rótulos son cortos ──

    Un rango sin unidad obliga a adivinar qué se acota: «de 2 a 5» no dice si
    son kilos, pesos o cajas. Puesta dentro y no en el rótulo, sigue estando a
    la vista cuando el campo tiene foco.

    El precio es el ancho, y por eso los rótulos son «Mín» y «Máx» y no «Desde»
    y «Hasta»: dentro de un rail de 13rem cada campo se queda en 85px, y con el
    hueco de la unidad restado no caben cinco letras — se veían «Des» y «Has»,
    que no dicen nada. El `aria-label` sí lleva el texto entero, así que lo que
    se acorta es lo que se ve, no lo que se anuncia.
--}}
@props([
    'label',
    // La propiedad pública del componente. Los dos campos escriben en su
    // `.min` y su `.max`, que es lo que llega al filtro como array.
    'model',
    'unit' => '',
    'step' => null,
    'minPlaceholder' => null,
    'maxPlaceholder' => null,
    // 28px en la franja densa, 32 en la normal (LDT-58).
    'dense' => false,
])

<div class="zygma-table-rango flex w-64 flex-col gap-2">
    <label class="text-xs font-medium text-content-muted">{{ $label }}</label>

    <div class="flex items-center gap-1.5">
        @foreach (['min', 'max'] as $extremo)
            <div class="relative min-w-0 flex-1">
                <input
                    type="number"
                    inputmode="decimal"
                    @if ($step !== null) step="{{ $step }}" @endif
                    wire:model.live.debounce.500ms="{{ $model }}.{{ $extremo }}"
                    {{-- Las dos claves, escritas enteras y no construidas con
                         el nombre del extremo: una clave que sale de concatenar
                         no la puede comprobar nadie, y el test que vigila que
                         el cromo no pida traducciones inexistentes se quedaba
                         mirando un «zygma-tables::table.range.» a medias. --}}
                    placeholder="{{ $extremo === 'min'
                        ? ($minPlaceholder ?? __('zygma-tables::table.range.min'))
                        : ($maxPlaceholder ?? __('zygma-tables::table.range.max')) }}"
                    aria-label="{{ $extremo === 'min'
                        ? __('zygma-tables::table.range.min_of', ['filter' => $label])
                        : __('zygma-tables::table.range.max_of', ['filter' => $label]) }}"
                    @class([
                        'w-full border border-line bg-panel tabular-nums text-content',
                        'h-7 rounded-md pl-2 text-[13px]' => $dense,
                        'h-8 rounded-lg pl-2.5 text-sm' => ! $dense,
                        'placeholder:text-content-subtle transition-colors',
                        'hover:border-primary-400 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500',
                        // El hueco de la unidad sólo se reserva si hay unidad:
                        // sin ella, un `pr-8` deja el número flotando a la
                        // izquierda de un vacío que no explica nada.
                        'pr-8' => $unit !== '',
                        'pr-2.5' => $unit === '',
                    ])
                >

                @if ($unit !== '')
                    <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-xs text-content-subtle">
                        {{ $unit }}
                    </span>
                @endif
            </div>

            {{-- El guión entre los dos campos. Es lo que los lee como UN rango
                 y no como dos filtros sueltos apilados. --}}
            @if ($extremo === 'min')
                <span class="shrink-0 text-content-subtle" aria-hidden="true">–</span>
            @endif
        @endforeach
    </div>
</div>
