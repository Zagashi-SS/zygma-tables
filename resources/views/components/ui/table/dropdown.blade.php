{{--
    El desplegable de la barra de tablas: columnas, masivas y lo que venga.

    Existe para que dos controles que hacen lo mismo —abrir un panel bajo un
    botón— no acaben con dos posicionamientos, dos sombras y dos transiciones
    ligeramente distintas. El botón lo pone quien lo usa, en `trigger`, y llama
    a `toggle($el)`; el panel es lo que hay dentro del componente.

    El panel se teletransporta a `#app-root` y se posiciona con `fixed`: dentro
    de la barra hay contenedores con `overflow`, y un desplegable absoluto se
    corta contra ellos (regla de la casa).

    El panel se viste como los paneles flotantes de zygma-ui: la sombra del
    diálogo y el cristal, por un contrato de clase (LDT-121, con DUI-51).
    Lleva `zygma-dialog-chrome` además de `bg-panel`. La app que importa
    `zygma-dialog.css` pinta el cristal, porque esa hoja va sin capa y gana a la
    utilidad; la que no la importa se queda con `bg-panel`. El motor no
    depende de zygma-ui ni lee sus tokens: sólo nombra la clase.
--}}
@props([
    // En píxeles, no en clase: el panel vive teletransportado y hay que saber
    // su ancho para colocarlo antes de pintarlo.
    'width' => 224,
    // El nombre del menú para el lector de pantalla: sin él, un `role="menu"`
    // se anuncia sólo como «menú» (LDT-121).
    'label' => null,
])

<div
    x-data="{
        open: false,
        arriba: false,
        disparador: null,
        pos: { top: 0, left: 0 },

        toggle(el) {
            this.disparador = el;
            this.open = ! this.open;

            if (! this.open) return;

            // El eje horizontal se puede resolver ya: el ancho lo declara el
            // componente. El vertical no, porque depende de cuánto mida el
            // panel, y eso sólo se sabe con el contenido pintado.
            this.pos = { top: el.getBoundingClientRect().bottom + 6, left: this.izquierda(el) };
            this.$nextTick(() => this.colocar());
        },

        izquierda(el) {
            const r = el.getBoundingClientRect();

            return Math.min(
                Math.max(8, r.right - {{ $width }}),
                window.innerWidth - {{ $width }} - 8,
            );
        },

        // Debajo del botón si cabe; encima si no.
        //
        // Se mide el panel real y no una constante: el mismo componente sirve a
        // un menú de tres líneas y a una cuadrícula de tres filas, y la última
        // fila de una tabla es justo donde no cabe. Si no cabe en ninguno de
        // los dos lados —una ventana muy baja— se queda abajo, que deja el
        // principio del panel a la vista en vez del final.
        colocar() {
            const panel = this.$refs.panel;
            if (! panel || ! this.disparador) return;

            const r = this.disparador.getBoundingClientRect();
            const alto = panel.offsetHeight;
            const hueco = 6;

            const cabeAbajo = r.bottom + hueco + alto <= window.innerHeight - 8;
            const cabeArriba = r.top - hueco - alto >= 8;

            this.arriba = ! cabeAbajo && cabeArriba;
            this.pos = {
                top: this.arriba ? r.top - hueco - alto : r.bottom + hueco,
                left: this.izquierda(this.disparador),
            };
        },
    }"
    @click.outside="open = false"
    @keydown.escape.window="open = false"
    {{-- Con el panel en `fixed`, scrollear lo dejaría flotando lejos de su
         botón: se cierra, que es lo que espera cualquiera que mueva la rueda. --}}
    @scroll.window="open = false"
    {{ $attributes->class(['shrink-0']) }}
>
    {{ $trigger }}

    {{-- A `#app-root`, el contenedor que lleva `.dark` en las apps del
         boilerplate: en `body` el panel perdería el modo oscuro. Una app sin
         ese contenedor lo pone en la clase de `<html>`, y ahí `body` sirve; el
         `:has()` elige el que exista, sin configurar nada (LDT-145). --}}
    <template x-teleport="#app-root, body:not(:has(#app-root))">
        <div
            x-ref="panel"
            x-show="open"
            x-cloak
            role="menu"
            @if ($label) aria-label="{{ $label }}" @endif
            {{-- Entra desde el lado por el que se abre: bajando si cuelga del
                 botón, subiendo si se voltea. Con una sola dirección, el panel
                 volteado parecía empujado hacia dentro de la pantalla. --}}
            x-transition:enter="transition ease-out duration-150"
            :class="arriba ? 'origin-bottom' : 'origin-top'"
            x-transition:enter-start="opacity-0 scale-[0.98]"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-75"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            :style="`top: ${pos.top}px; left: ${pos.left}px; width: {{ $width }}px`"
            class="zygma-dialog-chrome fixed z-50 overflow-hidden rounded-xl border border-line bg-panel backdrop-blur-md shadow-[0_24px_64px_-16px_rgba(0,0,0,0.45)] dark:shadow-[0_28px_72px_-18px_rgba(0,0,0,0.8)]"
        >
            {{ $slot }}
        </div>
    </template>
</div>
