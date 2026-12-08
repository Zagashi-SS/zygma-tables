/*
 * La lógica de una celda editable (LDT-70 en adelante), registrada una vez por
 * página como `Alpine.data('zygmaTableCelda')` (LDT-131).
 *
 * Antes iba entera en el `x-data` de cada celda: unos 16 KB de fuente, con sus
 * comentarios, repetidos en cada una y en cada render. En la captura, 336
 * celdas eran 5,4 MB de los 7,3 del componente, y cada guardado los volvía a
 * pintar y a mandar. Ahora cada celda sólo lleva lo suyo, en `celda`: su tipo,
 * su fila y su columna, su valor y lo poco más que la distingue de las demás.
 *
 * Llega con el bloque de assets de Livewire de `zygma-table.blade.php`, que lo
 * pone una vez por página antes de que Alpine inicie la tabla: en la primera
 * carga, en `wire:navigate` y en un componente que entra después. Ninguna
 * aplicación tiene que tocar su Vite. Es el mismo camino que `<x-zygma-select>`
 * en zygma-ui.
 *
 * Sin una sola barra invertida, ni un `$` seguido de un dígito: en la primera
 * carga, Livewire mete los assets en el `<head>` con un `preg_replace`, que lee
 * esas secuencias como escapes del reemplazo. El selector del componente,
 * con sus dos puntos escapados, llegaba sin el escape y cada guardado
 * reventaba. Por eso la raíz del componente es `$wire.$el` y los dígitos van
 * como `[^0-9]`. Lo vigila un test del paquete.
 *
 * Los nombres —`valor`, `editando`, `error`, `aviso`, `abrir()`…— son los de
 * siempre: la tabla, los editores de la vista y el humo los leen desde fuera.
 * Lo que la celda usa sin declararlo aquí —`esActiva()`, `enOtraFila()`,
 * `llegarPorTab()`, `activa`, `buscar()`, `opciones`, `pedirFila()`,
 * `editaConUnClic`— es de la tabla, que es la que sabe cuál está activa
 * (LDT-71).
 */
(function () {
  function registrar(Alpine) {
    if (Alpine.__zygmaTableCelda) return;
    Alpine.__zygmaTableCelda = true;

    Alpine.data("zygmaTableCelda", (celda) => ({
      // Lo fijo de esta celda, tal como lo calcula `celda.blade.php`.
      celda,
      editando: false,
      enviando: false,
      borrador: celda.tipo === "checkbox" ? celda.valor : "",
      error: null,
      // Lo que no entró y por qué; no es un error, no impide guardar (LDT-89).
      aviso: null,
      limite: celda.limite,
      valor: celda.valor,
      // Las opciones de esta fila, si las da un closure (LDT-105).
      opcionesDeFila: celda.opcionesDeFila,
      // De qué es lo que se edita, para el título de un editor (LDT-111).
      contextoDeFila: celda.contexto,
      // Si el último `change` del select vino del teclado (LDT-72).
      porTeclado: false,
      // Si se abrió con el ratón: el editor propio despliega su lista.
      conLista: false,
      // La tecla que abrió la celda, para el buscador de un editor propio.
      tecleado: "",

      init() {
        // Con `digits`, sólo dígitos y no más de los que caben (LDT-88). Lo
        // tecleado y lo pegado ya llegan limpios (`alTeclear`, `alPegar`);
        // esto recoge lo demás, como la tecla con la que se abrió la celda.
        if (this.limite.digitos) {
          this.$watch("borrador", (nuevo) => {
            const texto = String(nuevo ?? "");
            const digitos = texto.replace(/[^0-9]/g, "");
            const limpio = digitos.slice(0, this.limite.max ?? undefined);
            if (limpio === texto) return;
            this.aviso =
              digitos !== texto
                ? this.limite.avisos.digitos
                : this.limite.avisos.maximo;
            this.borrador = limpio;
          });
        }
        // Con un editor propio, en un select o una fecha decidir confirma:
        // el bloque sólo cambia `borrador`, y quien guarda es la celda
        // (LDT-78). En la fecha es lo que guarda el clic en un día, que
        // no avisa con Enter (LDT-97).
        //
        // Un tick después: si el editor avisa además de cómo eligió —el
        // Enter de un selector predictivo guarda y baja (LDT-93)—, ese
        // aviso llega antes y se lleva la celda adonde va. Confirmar aquí
        // en el acto guardaba sin moverse.
        if (this.celda.guardaAlDecidir) {
          this.$watch("borrador", () =>
            this.$nextTick(() => {
              if (
                this.editando &&
                !this.enviando &&
                this.borrador !== this.valor
              )
                this.confirmar();
            }),
          );
        }
        // La casilla guarda por aquí y sólo por aquí (LDT-98): el clic
        // cambia `borrador` por su `x-model`, y Espacio lo invierte.
        // Volver a lo que era tras un fallo no guarda: ya es el valor.
        if (this.celda.tipo === "checkbox") {
          this.$watch("borrador", (nuevo) => {
            if (nuevo !== this.valor) this.guardarCasilla();
          });
        }
      },

      // Copia el editor propio del molde de la tabla (LDT-78). Alpine no
      // recorre lo que se añade mientras inicia el `x-if`, así que se inicia
      // a mano; `_x_marker` evita que se inicie dos veces. La casilla lo
      // copia así al montarse, sin más: el foco es de la celda (LDT-98).
      copiarMolde(contenedor) {
        const molde = contenedor
          .closest("table")
          .querySelector(
            `template[data-editor-de='${CSS.escape(this.celda.indice)}']`,
          );
        contenedor.append(molde.content.cloneNode(true));
        [...contenedor.children].forEach((hijo) => Alpine.initTree(hijo));
      },

      // Al abrirse, después de copiarlo se enfoca su primer control, y si se
      // abrió con el ratón y ese control anuncia un desplegable, se
      // despliega, como el select del motor.
      montar(contenedor) {
        this.copiarMolde(contenedor);
        setTimeout(() => {
          const control = contenedor.querySelector(
            ":is(button, input, select, textarea, [tabindex]):not([tabindex='-1']):not(:disabled)",
          );
          if (!control) return;
          control.focus();
          // Lo que ya despliega su lista al tomar el foco no se pulsa:
          // un clic podría cerrarla (LDT-93).
          if (
            this.conLista &&
            control.hasAttribute("aria-haspopup") &&
            control.getAttribute("aria-expanded") !== "true"
          )
            control.click();
        });
      },

      // Si el elemento está en la celda, contando un panel que el editor
      // propio haya teletransportado fuera: Alpine deja el camino de vuelta
      // en `_x_teleportBack`.
      dentro(elemento) {
        for (
          let nodo = elemento;
          nodo;
          nodo = nodo._x_teleportBack ?? nodo.parentElement
        ) {
          if (nodo === this.$root) return true;
        }
        return false;
      },

      abrir(inicial = null, conLista = false) {
        if (this.editando || this.enviando) return;
        this.borrador = inicial ?? this.valor;
        // Antes de abrir y no en el tick: `montar()` lo lee en su propio
        // `setTimeout`, que puede correr antes que el `$nextTick` de aquí,
        // y leería el de la vez anterior.
        this.conLista = conLista;
        this.editando = true;
        this.$nextTick(() => {
          // Puede no haber campo: quien escribe y pulsa Enter de un
          // tirón confirma antes de este tick, y la celda ya se cerró.
          // El editor propio se enfoca al montarse, en `montar()`.
          const entrada = this.$refs.entrada;
          if (!entrada) return;
          entrada.focus();
          if (entrada.tagName === "SELECT") {
            // Sólo desde el ratón. Sin un gesto reciente el navegador
            // lo niega, y la lista se abre con Alt+↓, como siempre.
            if (conLista)
              try {
                entrada.showPicker();
              } catch {}
            return;
          }
          // Entrar sin tecla selecciona todo, para reemplazar de un
          // golpe; entrar escribiendo deja el cursor tras esa tecla.
          if (inicial === null) entrada.select();
          else
            entrada.setSelectionRange(
              entrada.value.length,
              entrada.value.length,
            );
        });
      },

      // Devuelve si la celda se cerró bien: guardada, o sin nada que
      // guardar. Enter en la última fila sólo pide otra si es así (LDT-80).
      async confirmar(destino = null) {
        if (!this.editando || this.enviando) return false;
        const raiz = this.$root;
        this.aviso = null;

        // Volver al valor de antes no va al servidor, y olvida el error de
        // un intento fallido, como Escape: si no, la celda se quedaba
        // marcada con su valor bueno (LDT-110). La entrada en la bolsa de
        // Livewire se queda, pero la celda sólo la lee después de guardar,
        // y ese guardado la reescribe.
        if (this.borrador === this.valor) {
          this.error = null;
          this.cerrar(destino);
          return true;
        }

        // A dónde va el foco se apunta por fila y columna, no por
        // elemento: guardar vuelve a pintar, y el morph pudo sustituir la
        // celda —la del valor nuevo es otra, por su `wire:key`— o correr
        // las filas. La promesa de `$wire` se resuelve tras el morph, así
        // que al volver ya se puede buscar, desde la raíz del componente,
        // que el morph nunca sustituye. Sin destino, va a la activa de la
        // tabla: la que se pulsó mientras guardaba, o ésta. Volver a ésta
        // le quitaba el foco a la pulsada si la fila se mudó (LDT-112).
        const componente = this.$wire.$el;
        const ir = destino && this.direccion(destino);
        const guardo = await this.guardar(this.borrador);

        // El foco vuelve si se pidió un destino, o si sigue en la celda o
        // se perdió; no si el usuario ya pulsó en otro sitio: robárselo
        // sería peor que el error.
        const foco = document.activeElement;
        const devolver =
          destino || foco === document.body || raiz.contains(foco);

        if (guardo) {
          // Por si el morph conservó la celda: pasa cuando lo guardado
          // se lee igual que lo que había, como `10` sobre `10.00`.
          this.editando = false;
          if (devolver)
            (ir
              ? componente.querySelector(ir)
              : this.activa && this.buscar(componente, this.activa)
            )?.focus();
          return true;
        }

        // La celda se queda abierta con lo escrito para corregirlo. Tras
        // el tick, porque un campo todavía deshabilitado no toma foco.
        if (devolver) this.$nextTick(() => this.$refs.entrada?.focus());
        return false;
      },

      // Enter guarda y baja. Sin fila debajo —o con Ctrl, desde cualquier
      // fila— además le pide otra a la app, si la tabla la ofrece con
      // `append-on-enter` (LDT-80); nunca si guardar falló.
      async alPulsarEnter(evento) {
        const raiz = this.$root;
        // La tabla se toma antes de guardar: guardar repinta, y esta celda
        // —la del valor nuevo es otra— ya no estará en el documento.
        const tabla = raiz.closest("table");
        // Con un editor propio llega `zygma-cell-enter`, que trae las teclas
        // en su `detail`: un `CustomEvent` no tiene `ctrlKey` (LDT-130).
        const conCtrl =
          evento.ctrlKey ||
          evento.metaKey ||
          evento.detail?.ctrlKey ||
          evento.detail?.metaKey;
        const abajo = conCtrl ? null : this.enOtraFila(raiz, 1);
        if ((await this.confirmar(abajo)) && (conCtrl || !abajo))
          this.pedirFila(tabla, conCtrl);
      },

      // Lo que se pulsa entre abrir y que el campo exista todavía cae en la
      // celda, y se atiende como si fuera el campo: las letras se suman al
      // borrador —en texto y número— y Enter y Escape hacen lo suyo. Sin
      // esto, quien escribe rápido pierde teclas. Y no sube a la tabla, que
      // con una flecha movería la celda activa mientras el editor se abre.
      // Sin editar, Enter o F2 abren, y una letra abre escribiéndola.
      alPulsarTecla(evento) {
        if (this.editando) {
          if (evento.target !== this.$root) return;
          evento.stopPropagation();
          if (evento.key === "Enter") {
            evento.preventDefault();
            this.alPulsarEnter(evento);
          } else if (evento.key === "Escape") {
            evento.preventDefault();
            this.cancelar();
          } else if (this.celda.escribe && evento.key.length === 1) {
            evento.preventDefault();
            this.borrador += evento.key;
          } else if (this.celda.guardaTecleado && evento.key.length === 1) {
            evento.preventDefault();
            this.tecleado += evento.key;
          }
          return;
        }
        if (
          (evento.key === "Enter" && !evento.ctrlKey && !evento.metaKey) ||
          evento.key === "F2"
        ) {
          evento.preventDefault();
          this.abrir();
          return;
        }
        if (
          evento.key.length === 1 &&
          !evento.ctrlKey &&
          !evento.metaKey &&
          !evento.altKey
        ) {
          evento.preventDefault();
          if (this.celda.guardaTecleado) this.tecleado = evento.key;
          this.abrir(this.celda.escribe ? evento.key : null);
        }
      },

      // Lo llama el watch de `borrador` (LDT-98), que es el único camino:
      // antes `alternar()` cambiaba y guardaba, y con el watch habría
      // guardado dos veces.
      async guardarCasilla() {
        if (this.enviando) return;
        const raiz = this.$root;
        const componente = this.$wire.$el;
        const ir = this.direccion(raiz);

        if (await this.guardar(this.borrador)) {
          // La celda del valor nuevo es otra, y el foco se fue con la vieja.
          if (document.activeElement === document.body)
            componente.querySelector(ir)?.focus();
          return;
        }

        this.borrador = this.valor;
      },

      // Lo que no se guarda lo dice (regla 9). Un 403 o un 500 rechazan la
      // promesa; sin el `catch`, la celda se quedaría deshabilitada.
      async guardar(valor) {
        this.enviando = true;
        // Una celda combinada guarda en todas las filas que cubre: en una
        // sola, partiría su grupo (LDT-107).
        const cubre = this.$root
          .closest("[data-cubre]")
          ?.dataset.cubre.split(" ");
        const guardo = await (
          cubre
            ? this.$wire.updateGroupCell(cubre, this.celda.indice, valor)
            : this.$wire.updateCell(this.celda.clave, this.celda.indice, valor)
        ).catch(() => false);
        this.enviando = false;
        this.error =
          guardo === true
            ? null
            : this.$wire.$errors.first(this.celda.campoDeError);
        return guardo === true;
      },

      // El selector de una celda por su fila y su columna: la suya o, si al
      // guardar la fila se unió a un grupo, la combinada que la abarca (LDT-112).
      direccion(elemento) {
        const fila = CSS.escape(elemento.dataset.fila);
        const columna = `[data-columna='${CSS.escape(elemento.dataset.columna)}']`;
        return `[data-editable][data-fila='${fila}']${columna}, [data-cubre~='${fila}'] [data-editable]${columna}`;
      },

      cancelar() {
        this.error = null;
        this.cerrar();
      },

      // Las opciones del select como pares `[valor, rótulo]`: las de la
      // fila, si las da un closure (LDT-105), o las de la columna.
      pares() {
        return this.opcionesDeFila
          ? this.opcionesDeFila.map((o) => [o.value, o.label])
          : this.opciones[this.celda.indice];
      },

      // Lo que se pegaría de vuelta (LDT-113): el rótulo de un select, Sí o
      // No en una casilla, y la fecha en ISO, que es lo que otra fecha
      // acepta. Lo leen Ctrl+C y el Ctrl+D de la tabla (LDT-134). Un
      // reemplazo da `null`: su valor no está en el navegador.
      textoCopiable() {
        if (this.celda.reemplaza) return null;
        const tipo = this.celda.tipo;
        return tipo === "checkbox"
          ? this.valor
            ? this.celda.si
            : this.celda.no
          : tipo === "select"
            ? (this.pares().find(([clave]) => clave === this.valor)?.[1] ?? "")
            : String(this.valor ?? "");
      },

      // Ctrl+C sobre la celda sin editar. Con el editor abierto, el evento
      // viene del campo y es suyo.
      copiar(evento) {
        const texto =
          evento.target === this.$root ? this.textoCopiable() : null;
        if (texto === null) return;
        evento.preventDefault();
        evento.clipboardData.setData("text/plain", texto);
      },

      // Una tecla que no es dígito no entra; una que ya no cabe tampoco
      // —el `maxlength` la para—, y las dos se avisan (LDT-89).
      alTeclear(evento) {
        // Con un editor propio, la tecla puede caer en algo que no es un
        // campo —un botón suyo, o un `keydown` sintético sin `key`— y
        // aquí no hay nada que medir (LDT-111).
        const campo = evento.target;
        if (
          typeof campo.value !== "string" ||
          evento.key?.length !== 1 ||
          evento.ctrlKey ||
          evento.metaKey ||
          evento.altKey
        )
          return;
        if (this.limite.digitos && /[^0-9]/.test(evento.key)) {
          evento.preventDefault();
          this.aviso = this.limite.avisos.digitos;
        } else if (
          this.limite.max !== null &&
          campo.value.length - (campo.selectionEnd - campo.selectionStart) >=
            this.limite.max
        ) {
          this.aviso = this.limite.avisos.maximo;
        }
      },

      // Lo pegado que no cabe se recorta y se avisa. Con dígitos se pega a
      // mano, ya limpio: el `maxlength` del navegador cortaría antes de
      // limpiar, y una CLABE pegada con espacios perdería dígitos (LDT-88).
      alPegar(evento) {
        const campo = evento.target;
        if (typeof campo.value !== "string") return;
        const pegado = evento.clipboardData?.getData("text") ?? "";
        const limpio = this.limite.digitos
          ? pegado.replace(/[^0-9]/g, "")
          : pegado;
        const cabe =
          this.limite.max === null
            ? Infinity
            : this.limite.max -
              (campo.value.length -
                (campo.selectionEnd - campo.selectionStart));
        if (pegado !== "" && limpio === "")
          this.aviso = this.limite.avisos.digitos;
        else if (limpio.length > cabe) this.aviso = this.limite.avisos.maximo;
        if (!this.limite.digitos) return;
        evento.preventDefault();
        campo.setRangeText(
          limpio.slice(0, cabe),
          campo.selectionStart,
          campo.selectionEnd,
          "end",
        );
        this.borrador = campo.value;
      },

      cerrar(destino = null) {
        // La raíz se resuelve antes de cerrar: `$root` se busca desde el
        // elemento que disparó el evento, y tras el tick el campo ya no
        // está en el documento. Y puede no haberla, si un render del
        // servidor se llevó la celda mientras se editaba.
        const raiz = this.$root;
        this.editando = false;
        this.aviso = null;
        this.tecleado = "";
        this.$nextTick(() => {
          if (destino) return destino.focus();
          // Sin destino, el foco vuelve a la celda sólo si se perdió al
          // cerrar el campo o sigue en ella: si el usuario ya pulsó otra
          // celda, robárselo lo dejaba donde no quería (LDT-78).
          const foco = document.activeElement;
          if (!foco || foco === document.body || raiz?.contains(foco))
            raiz?.focus();
        });
      },
    }));
  }

  // Alpine puede estar ya arrancado (`wire:navigate`, un componente que entra
  // después) o arrancar después, en la primera carga.
  if (window.Alpine) registrar(window.Alpine);
  else document.addEventListener("alpine:init", () => registrar(window.Alpine));
})();
