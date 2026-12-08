{{--
    Paginador de ancho constante.

    Con 12 páginas caben todas; con 300 no, y una fila que crece hasta romper el
    pie no es un paginador. Aquí el número de casillas es siempre el mismo —dos
    extremos, la página actual con un vecino a cada lado y hasta dos elipsis—,
    así que la fila mide lo mismo en la página 1 que en la 147.

    En móvil los números desaparecen: saltar a la página 7 con el pulgar nunca
    fue una acción real, y «Página 3 de 12» dice lo mismo en el ancho que hay.

    No lleva el resumen de texto: ese vive en el pie, donde se lee junto al
    selector de cantidad.
--}}
@php
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();

    // Cada tabla pagina con su propio nombre para no pisarse con la de al lado
    // (LDT-23). El paginador ya lo sabe, así que la vista se lo pregunta en vez
    // de asumir `'page'`: sin esto los botones movían el paginador equivocado.
    $pageName = $paginator->getPageName();

    // Siempre siete casillas cuando hay de sobra, y el mismo ancho en la
    // página 1 que en la 147. Es la diferencia entre acotar el paginador y
    // sólo abreviarlo: una ventana que crece de seis a siete casillas mueve el
    // pie entero cada vez que cruzas el umbral.
    if ($last <= 7) {
        $slots = range(1, $last);
    } elseif ($current <= 4) {
        $slots = [...range(1, 5), '…', $last];              // 1 2 3 4 5 … 12
    } elseif ($current >= $last - 3) {
        $slots = [1, '…', ...range($last - 4, $last)];      // 1 … 8 9 10 11 12
    } else {
        $slots = [1, '…', $current - 1, $current, $current + 1, '…', $last];
    }

    // Una sola barra de 32px, como el resto de controles de la tabla (LDT-58):
    // el borde y el alto son del contenedor, y cada casilla ocupa su alto
    // entero. Las casillas sólo se separan con un filete donde hay un cambio de
    // función —saltar al extremo no es lo mismo que avanzar—.
    //
    // Las flechas no llevan franja de fondo: a este alto, el gris las volvía
    // el elemento más pesado del pie, y los filetes ya separan los grupos.
    $cell = 'flex h-full w-8 shrink-0 items-center justify-center text-content-muted transition-colors duration-150 hover:bg-panel-alt hover:text-content focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500';
    $cellOff = 'flex h-full w-8 shrink-0 items-center justify-center text-content-subtle opacity-40';
    $divider = 'border-l border-line';
    $icon = 'size-3.5 stroke-[1.5]';
@endphp

<nav role="navigation" aria-label="{{ __('Pagination Navigation') }}"
    class="zygma-table-paginador inline-flex h-8 overflow-hidden rounded-lg border border-line bg-panel">

    {{-- Primera. Se esconde en móvil: con «anterior» a un toque, el salto al
         extremo es un cuarto botón que nadie busca en esa anchura. --}}
    @if ($paginator->onFirstPage())
        <span class="{{ $cellOff }} hidden sm:flex" aria-hidden="true">@svg('lucide-chevrons-left', $icon)</span>
    @else
        <button type="button" wire:click="gotoPage(1, '{{ $pageName }}')" aria-label="{{ __('zygma-tables::table.first_page') }}"
            class="{{ $cell }} hidden cursor-pointer sm:flex">@svg('lucide-chevrons-left', $icon)</button>
    @endif

    @if ($paginator->onFirstPage())
        <span class="{{ $cellOff }} sm:border-l sm:border-line" aria-hidden="true">@svg('lucide-chevron-left', $icon)</span>
    @else
        <button type="button" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled"
            aria-label="{{ __('zygma-tables::pagination.previous') }}"
            class="{{ $cell }} cursor-pointer sm:border-l sm:border-line">@svg('lucide-chevron-left', $icon)</button>
    @endif

    {{-- Móvil: posición en palabras. --}}
    <span class="zygma-table-posicion {{ $divider }} flex items-center justify-center px-3 text-sm text-content-muted tabular-nums sm:hidden">
        {{ __('zygma-tables::table.page_of', ['current' => $current, 'last' => $last]) }}
    </span>

    {{-- Escritorio: la ventana. `tabular-nums` evita que la fila se mueva al
         pasar de 9 a 10, porque las cifras dejan de tener anchos distintos. --}}
    <span class="{{ $divider }} hidden items-center sm:flex">
        @foreach ($slots as $slot)
            @if ($slot === '…')
                <span class="flex h-full w-8 items-center justify-center text-content-subtle" aria-hidden="true">…</span>
            @elseif ($slot === $current)
                {{-- En tinte y no llena: llena, la página actual era lo que más
                     pesaba del pie (LDT-58). --}}
                <span aria-current="page"
                    class="flex h-full w-8 shrink-0 items-center justify-center bg-primary-500/10 text-sm font-semibold text-primary-700 tabular-nums dark:text-primary-400">
                    {{ $slot }}
                </span>
            @else
                <button type="button" wire:click="gotoPage({{ $slot }}, '{{ $pageName }}')"
                    aria-label="{{ __('Go to page :page', ['page' => $slot]) }}"
                    class="{{ $cell }} cursor-pointer text-sm tabular-nums">{{ $slot }}</button>
            @endif
        @endforeach
    </span>

    @if ($paginator->hasMorePages())
        <button type="button" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled"
            aria-label="{{ __('zygma-tables::pagination.next') }}"
            class="{{ $divider }} {{ $cell }} cursor-pointer">@svg('lucide-chevron-right', $icon)</button>
    @else
        <span class="{{ $divider }} {{ $cellOff }}" aria-hidden="true">@svg('lucide-chevron-right', $icon)</span>
    @endif

    @if ($paginator->hasMorePages())
        <button type="button" wire:click="gotoPage({{ $last }}, '{{ $pageName }}')" aria-label="{{ __('zygma-tables::table.last_page') }}"
            class="{{ $divider }} {{ $cell }} hidden cursor-pointer sm:flex">@svg('lucide-chevrons-right', $icon)</button>
    @else
        <span class="{{ $divider }} {{ $cellOff }} hidden sm:flex" aria-hidden="true">@svg('lucide-chevrons-right', $icon)</span>
    @endif

</nav>
